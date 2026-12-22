<?php

namespace App\Console\Commands;

use Database\Seeders\KnowledgeDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrepareStaging extends Command
{
    protected $signature = 'helpdesk:prepare-staging {--seed-demo : Khởi tạo dữ liệu tra cứu mẫu}';

    protected $description = 'Chuẩn bị database staging trước khi khởi động API';

    public function handle(): int
    {
        if (! app()->environment('staging') || DB::getDriverName() !== 'pgsql') {
            $this->error('Lệnh này yêu cầu APP_ENV=staging và PostgreSQL.');

            return self::FAILURE;
        }

        // A session lock also works on an empty database. Use the session pooler on Supabase.
        $connection = DB::connection();
        $connection->selectOne('SELECT pg_advisory_lock(hashtext(current_schema()), hashtext(?))', ['helpdesk:prepare-staging']);

        try {
            $migration = $this->call('migrate', ['--force' => true]);
            if ($migration !== self::SUCCESS || ! $this->option('seed-demo')) {
                return $migration;
            }

            $seed = $this->call('db:seed', ['--force' => true]);
            if ($seed !== self::SUCCESS) {
                return $seed;
            }

            $sample = $this->call('db:seed', ['--force' => true, '--class' => KnowledgeDemoSeeder::class]);
            if ($sample !== self::SUCCESS) {
                return $sample;
            }

            return $this->call('rag:index', ['--sync' => true]);
        } finally {
            $connection->selectOne('SELECT pg_advisory_unlock(hashtext(current_schema()), hashtext(?))', ['helpdesk:prepare-staging']);
        }
    }
}
