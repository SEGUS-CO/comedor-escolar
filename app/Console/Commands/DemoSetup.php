<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Process;

/**
 * Rebuilds the presentation database: drops and recreates the schema (as comedor_owner), runs the
 * dbmate migrations, loads db/seeds/presentation.sql and gives the demo users their demo password.
 * The SQL never contains passwords; they are hashed here.
 *
 * Refuses to run unless APP_ENV=local AND the database is listed in config('demo.databases').
 */
#[Signature('demo:setup')]
#[Description('Rebuild the local demo database (comedor_dev) with the presentation data. Local only.')]
class DemoSetup extends Command
{
    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error(__('demo_setup.refused_env', ['env' => app()->environment()]));

            return self::FAILURE;
        }
        $url = (string) env('DATABASE_URL');
        $owner = DB::connection('owner');
        $database = $owner->getDatabaseName();
        if ($url === '' || ! in_array($database, config('demo.databases'), true)
            || DB::connection()->getDatabaseName() !== $database) {
            $this->error(__('demo_setup.refused_db', ['db' => $database ?: '?', 'allowed' => implode(', ', config('demo.databases'))]));

            return self::FAILURE;
        }

        $this->info(__('demo_setup.reset', ['db' => $database]));
        $owner->unprepared('DROP SCHEMA public CASCADE; CREATE SCHEMA public AUTHORIZATION comedor_owner;
            REVOKE CREATE ON SCHEMA public FROM PUBLIC; GRANT USAGE ON SCHEMA public TO comedor_app;');
        $owner->disconnect();

        $this->info(__('demo_setup.migrate'));
        $result = Process::path(base_path())->run([config('demo.dbmate'), '--url', $url,
            '--migrations-dir', 'db/migrations', '--no-dump-schema', 'up']);
        $this->line(trim($result->output()));
        if ($result->failed()) {
            $this->error(trim($result->errorOutput()));

            return self::FAILURE;
        }

        $this->info(__('demo_setup.seed'));
        $owner->unprepared(file_get_contents(base_path(config('demo.seed'))));

        $hash = Hash::make(config('demo.password'));
        $owner->table('users')->whereIn('email', array_keys(config('demo.users')))->update(['password' => $hash]);

        // The seed's predictable tokens (DEMO-<code>) get their ciphertext here, because only Laravel
        // knows APP_KEY: their stickers can then be printed again without reissuing them.
        $tokens = $owner->select("SELECT t.id, 'DEMO-' || s.student_code AS token FROM student_qr_tokens t
            JOIN students s ON s.id = t.student_id
            WHERE t.revoked_at IS NULL AND t.token_encrypted IS NULL AND t.token_hash = sha256(convert_to('DEMO-' || s.student_code, 'UTF8'))");
        foreach ($tokens as $t) {
            $owner->update('UPDATE student_qr_tokens SET token_encrypted = ? WHERE id = ?', [Crypt::encryptString($t->token), $t->id]);
        }

        $this->table([__('demo_setup.email'), __('demo_setup.role'), __('demo_setup.password')],
            collect(config('demo.users'))->map(fn ($role, $email) => [$email, $role, config('demo.password')])->values());
        $this->info(__('demo_setup.done'));

        return self::SUCCESS;
    }
}
