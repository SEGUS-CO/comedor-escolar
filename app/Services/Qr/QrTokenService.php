<?php

namespace App\Services\Qr;

use App\Models\Student;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Opaque, revocable QR tokens (ARCHITECTURE §10). A token is 32 random bytes (base64url). The database
 * keeps sha256(token) for lookups and, since 2026-12-03, the token encrypted with APP_KEY so the SAME
 * sticker can be printed again. Two different actions:
 *   - print (qr_tokens.print): prints the current token; invalidates nothing;
 *   - reissue (qr_tokens.manage): revokes the current token and creates a new one (loss or theft).
 * A token issued before the ciphertext existed cannot be printed again: it must be reissued.
 */
class QrTokenService
{
    /** Side of the logo box over a QR, as a fraction of the QR side (with High error correction). */
    public const LOGO_RATIO = 0.24;

    public const REISSUE_PREFIX = 'REISSUED: ';

    /** Issues a token for a student WITHOUT an active one (the database allows one active per student). */
    public function issue(Student $student): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        DB::insert(
            "INSERT INTO student_qr_tokens (school_id, student_id, token_hash, token_hint, token_encrypted, created_by, updated_by)
             VALUES (?, ?, decode(?, 'hex'), ?, ?, ?, ?)",
            [$student->school_id, $student->id, hash('sha256', $token), substr($token, -4), Crypt::encryptString($token),
                auth()->id(), auth()->id()]
        );

        return $token;
    }

    /** Loss or theft: revokes the active token (its stickers stop working) and issues a new one. */
    public function reissue(Student $student, string $reason): string
    {
        return DB::transaction(function () use ($student, $reason) {
            $this->revokeActive($student, self::REISSUE_PREFIX.$reason);

            return $this->issue($student);
        });
    }

    /** @param  Collection<int, Student>  $students */
    public function reissueMany(Collection $students, string $reason): int
    {
        return DB::transaction(fn () => $students->each(fn (Student $s) => $this->reissue($s, $reason))->count());
    }

    public function revokeActive(Student $student, string $reason): int
    {
        return DB::update(
            'UPDATE student_qr_tokens SET revoked_at = now(), revoked_by = ?, revocation_reason = ?, updated_by = ?
              WHERE student_id = ? AND revoked_at IS NULL',
            [auth()->id(), mb_substr($reason, 0, 200), auth()->id(), $student->id]
        );
    }

    /**
     * Active token of each student, keyed by student id.
     *
     * @param  array<int>  $studentIds
     * @return Collection<int, object{student_id:int, hint:string, issued_at:string, token:?string}> token = null: cannot be reprinted
     */
    public function activeTokens(array $studentIds): Collection
    {
        if ($studentIds === []) {
            return collect();
        }
        $rows = DB::select(
            "SELECT student_id, token_hint AS hint, issued_at, encode(token_hash, 'hex') AS hash_hex, token_encrypted
               FROM student_qr_tokens WHERE revoked_at IS NULL AND student_id IN (".implode(',', array_fill(0, count($studentIds), '?')).')',
            array_values($studentIds)
        );

        return collect($rows)->mapWithKeys(fn ($r) => [(int) $r->student_id => (object) [
            'student_id' => (int) $r->student_id,
            'hint' => $r->hint,
            'issued_at' => $r->issued_at,
            'token' => $this->decrypt($r->token_encrypted, $r->hash_hex),
        ]]);
    }

    /**
     * Sticker data for printing. Students without any active token get their FIRST token (that
     * invalidates nothing); students whose token cannot be reprinted are returned in `needsReissue`.
     *
     * @param  Collection<int, Student>  $students
     * @return array{stickers: Collection<int, array{student: Student, token: string}>, needsReissue: Collection<int, Student>}
     */
    public function forPrinting(Collection $students): array
    {
        return DB::transaction(function () use ($students) {
            $active = $this->activeTokens($students->pluck('id')->all());
            $stickers = collect();
            $needsReissue = collect();
            foreach ($students as $student) {
                $row = $active->get($student->id);
                if ($row === null) {
                    $stickers->push(['student' => $student, 'token' => $this->issue($student)]);
                } elseif ($row->token === null) {
                    $needsReissue->push($student);
                } else {
                    $stickers->push(['student' => $student, 'token' => $row->token]);
                }
            }

            return ['stickers' => $stickers, 'needsReissue' => $needsReissue];
        });
    }

    /** The clear token, only if the ciphertext decrypts AND matches the stored hash. */
    private function decrypt(?string $ciphertext, string $hashHex): ?string
    {
        if ($ciphertext === null) {
            return null;
        }
        try {
            $token = Crypt::decryptString($ciphertext);
        } catch (DecryptException) {
            return null;   // APP_KEY changed without APP_PREVIOUS_KEYS: reissue
        }

        return hash_equals($hashHex, hash('sha256', $token)) ? $token : null;
    }

    /**
     * The QR as inline SVG markup. $forLogo: High error correction (30%), because the sticker sheet lays
     * the school logo over the center (see qr/stickers-print, at most LOGO_RATIO of the side).
     */
    public function svg(string $token, int $size = 180, bool $forLogo = false): string
    {
        $result = (new Builder(
            writer: new SvgWriter,
            writerOptions: [SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true],
            data: $token,
            errorCorrectionLevel: $forLogo ? ErrorCorrectionLevel::High : ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 4,
        ))->build();

        return $result->getString();
    }
}
