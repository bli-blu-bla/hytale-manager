<?php

namespace App\Commands;

use App\Hytale\Backups;
use App\Hytale\ServerException;
use App\Hytale\Setup;
use App\Hytale\Updater;
use App\Hytale\Worlds;
use App\Jobs\Jobs;
use App\Jobs\Progress;
use App\Mods\Mods;
use App\Procd\ProcdException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('job', 'Führt den Auftrag aus var/job.json aus (startet das Dashboard über procd)')]
class JobCommand extends Command
{
    public function __invoke(OutputInterface $output): int
    {
        ini_set('memory_limit', '512M');
        $jobs = service(Jobs::class);
        $job = $jobs->read();
        if ($job === null || $job['state'] !== 'running') {
            $output->writeln('Kein Auftrag.');
            return self::SUCCESS;
        }
        $output->writeln($job['title']);
        $progress = new Progress(function (array $step, bool $new) use (&$job, $jobs, $output) {
            if ($new) {
                $output->writeln($step['message']);
            }
            $jobs->write($job = $step + $job);
        });

        $params = $job['params'];
        try {
            $result = match ($job['type']) {
                'setup' => service(Setup::class)->run($progress),
                'update' => service(Updater::class)->install($progress),
                'rollback' => service(Updater::class)->rollback($progress),
                'downloader' => service(Updater::class)->signIn($progress),
                'backup' => service(Backups::class)->createManually($progress),
                'restore' => service(Backups::class)->restoreManually($params['id'], $progress),
                'world-delete' => service(Worlds::class)->delete($params['name'], $progress),
                'mod-install' => service(Mods::class)->install($params['mod'], $progress),
                'mod-update' => service(Mods::class)->update($params['files'], $progress),
            };
            $job = ['state' => 'done', 'message' => $result, 'percent' => null, 'link' => null] + $job;
        } catch (\Throwable $e) {
            $message = match (true) {
                $e instanceof ProcdException => $e->userMessage(),
                $e instanceof ServerException => $e->getMessage(),
                default => 'Unerwarteter Fehler: ' . $e->getMessage(),
            };
            $output->writeln((string) $e);
            $job = ['state' => 'failed', 'message' => $message, 'percent' => null, 'link' => null] + $job;
        }
        $output->writeln($job['message']);
        $jobs->write($job);
        // Failures are shown in the dashboard; procd has nothing to report on top.
        return self::SUCCESS;
    }
}
