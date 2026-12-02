<?php

namespace App\Services\Qr;

use App\Models\Student;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Opaque, revocable QR tokens (ARCHITECTURE §10). A token is 32 random bytes (base64url); the
 * database keeps only sha256(token). The clear token exists only in the response that issues it
 * (screen or sticker sheet): it cannot be shown again, only replaced.
 */
class QrTokenService
{
    public const REVOKED_REISSUED = 'REISSUED';

    /** Revokes the active token (if any) and issues a new one. Returns the clear token. */
    public function issue(Student $student): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        DB::transaction(function () use ($student, $token) {
            $this->revokeActive($student, self::REVOKED_REISSUED);
            DB::insert(
                "INSERT INTO student_qr_tokens (school_id, student_id, token_hash, token_hint, created_by, updated_by)
                 VALUES (?, ?, decode(?, 'hex'), ?, ?, ?)",
                [$student->school_id, $student->id, hash('sha256', $token), substr($token, -4), auth()->id(), auth()->id()]
            );
        });

        return $token;
    }

    /**
     * Issues new tokens for many students at once (sticker printing).
     *
     * @return Collection<int, array{student: Student, token: string}>
     */
    public function issueMany(Collection $students): Collection
    {
        return DB::transaction(fn () => $students->map(fn (Student $s) => ['student' => $s, 'token' => $this->issue($s)]));
    }

    public function revokeActive(Student $student, string $reason): int
    {
        return DB::update(
            'UPDATE student_qr_tokens SET revoked_at = now(), revoked_by = ?, revocation_reason = ?, updated_by = ?
              WHERE student_id = ? AND revoked_at IS NULL',
            [auth()->id(), mb_substr($reason, 0, 200), auth()->id(), $student->id]
        );
    }

    /** The QR as inline SVG markup. */
    public function svg(string $token, int $size = 180): string
    {
        $result = (new Builder(
            writer: new SvgWriter,
            writerOptions: [SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true],
            data: $token,
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 4,
        ))->build();

        return $result->getString();
    }
}
