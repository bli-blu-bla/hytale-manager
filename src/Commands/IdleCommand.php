<?php

namespace App\Commands;

use App\Hytale\IdleStop;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('idle', 'Energiesparmodus: stoppt den Server, wenn lange niemand online war (läuft dauerhaft über procd)')]
class IdleCommand extends Command
{
    private const int EVERY = 15;

    public function __invoke(OutputInterface $output): int
    {
        $idle = service(IdleStop::class);
        while (true) {
            sleep(self::EVERY);
            // PHP remembers file sizes, but the log grows.
            clearstatcache();
            try {
                if ($idle->check()) {
                    $output->writeln('Niemand online, Server gestoppt.');
                }
            } catch (\Throwable $e) {
                $output->writeln('Energiesparmodus: ' . $e->getMessage());
            }
        }
    }
}
