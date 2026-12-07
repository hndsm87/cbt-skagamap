<?php

namespace App\Console\Commands;

use App\Services\SkagamapSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncSkagamapCommand extends Command
{
    protected $signature = 'cbt:sync-skagamap {--only=all : Scope sinkronisasi (all|master|users|students|schedules)}';

    protected $description = 'Sinkronisasi data master, staf, siswa, dan jadwal ujian dari API SkagaMap';

    public function handle(SkagamapSyncService $syncService): int
    {
        $only = (string) $this->option('only');
        $allowed = ['all', 'master', 'users', 'students', 'schedules'];

        if (! in_array($only, $allowed, true)) {
            $this->error('Opsi --only harus salah satu dari: '.implode(', ', $allowed));

            return self::FAILURE;
        }

        $this->info("Memulai sinkronisasi SkagaMap (scope: {$only})...");

        try {
            $summary = $syncService->syncScope($only);
        } catch (Throwable $exception) {
            $this->error('Sinkronisasi gagal: '.$exception->getMessage());

            return self::FAILURE;
        }

        $rows = collect($summary)
            ->map(fn (int $count, string $key): array => [$key, $count])
            ->values()
            ->all();

        $this->table(['Entitas', 'Jumlah Tersinkron'], $rows);
        $this->info('Sinkronisasi SkagaMap selesai.');

        return self::SUCCESS;
    }
}
