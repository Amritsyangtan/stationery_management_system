<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Support\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * mysqldump बाट database backup (storage/app/backups), पुराना backup आफैं हट्छन्।
 */
class ShopBackup extends Command
{
    protected $signature = 'shop:backup';

    protected $description = 'MySQL database backup';

    public function handle(): int
    {
        $cfg = config('database.connections.' . config('database.default'));
        if (($cfg['driver'] ?? '') !== 'mysql' && ($cfg['driver'] ?? '') !== 'mariadb') {
            $this->warn('MySQL मात्र समर्थित।');

            return self::SUCCESS;
        }
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $file = $dir . '/backup-' . now()->format('Y-m-d_His') . '.sql.gz';

        $cmd = sprintf(
            '%s --single-transaction --routines --default-character-set=utf8mb4 -h%s -P%s -u%s %s | gzip > %s',
            env('MYSQLDUMP_PATH', 'mysqldump'),
            escapeshellarg($cfg['host']), escapeshellarg((string) $cfg['port']), escapeshellarg($cfg['username']),
            escapeshellarg($cfg['database']), escapeshellarg($file)
        );
        $process = Process::fromShellCommandline($cmd, null, ['MYSQL_PWD' => (string) $cfg['password']], null, 600);
        $process->run();

        if (! $process->isSuccessful() || ! is_file($file) || filesize($file) < 100) {
            @unlink($file);
            Notifier::toPermission('setting.manage', 'Backup असफल', substr($process->getErrorOutput(), 0, 300), 'danger');
            $this->error('Backup असफल: ' . $process->getErrorOutput());

            return self::FAILURE;
        }

        $keep = max(3, (int) Setting::get('backup_keep_days', 30));
        foreach (File::files($dir) as $f) {
            if ($f->getMTime() < now()->subDays($keep)->getTimestamp()) {
                File::delete($f->getPathname());
            }
        }
        $this->info("Backup: {$file}");

        return self::SUCCESS;
    }
}
