<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use Illuminate\Console\Command;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'aeromonitor:backup';

    protected $description = 'Create an atomic SQLite backup using VACUUM INTO and retain the latest 7 snapshots';

    public function handle(): int
    {
        $connection = DB::connection();

        if (! $connection instanceof SQLiteConnection) {
            $this->error('Backup command supports SQLite connections only.');

            return self::FAILURE;
        }

        $backupDir = storage_path('app/backups');
        File::ensureDirectoryExists($backupDir);

        $filename = 'aeromonitor-'.now()->format('Y-m-d').'.sqlite';
        $targetPath = $backupDir.DIRECTORY_SEPARATOR.$filename;

        if (File::exists($targetPath)) {
            File::delete($targetPath);
        }

        $escapedPath = str_replace("'", "''", str_replace('\\', '/', $targetPath));
        $connection->statement("VACUUM INTO '{$escapedPath}'");

        $keepCount = (int) config('aeromonitor.backup_retention_count', 7);
        $files = collect(File::glob($backupDir.DIRECTORY_SEPARATOR.'aeromonitor-*.sqlite'))
            ->sortDesc()
            ->values();

        foreach ($files->slice($keepCount) as $oldFile) {
            File::delete($oldFile);
        }

        AppSetting::current()->update([
            'last_backup_at' => now(),
        ]);

        $this->info("SQLite backup saved to {$filename}.");

        return self::SUCCESS;
    }
}
