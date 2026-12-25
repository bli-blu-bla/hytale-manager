<?php

namespace App\Commands;

use App\Hytale\IdleStop;
use App\Wake\Doorbell;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('idle', 'Stoppt den leeren Server und startet ihn bei Beitrittsversuchen, wie eingestellt (läuft dauerhaft über procd)')]
class IdleCommand extends Command
{
    private const int EVERY = 5;

    public function __invoke(OutputInterface $output): int
    {
        $idle = service(IdleStop::class);
        $doorbell = service(Doorbell::class);
        $problem = null;
        while (true) {
            // PHP remembers file sizes, but the log grows.
            clearstatcache();
            try {
                if ($idle->check()) {
                    $output->writeln('Niemand online, Server gestoppt.');
                }
                if ($doorbell->wait(self::EVERY)) {
                    $output->writeln('Jemand möchte beitreten, Server gestartet.');
                }
                $problem = null;
            } catch (\Throwable $e) {
                // Not the same line every few seconds.
                if ($problem !== $e->getMessage()) {
                    $output->writeln('Fehler: ' . $problem = $e->getMessage());
                }
                sleep(1);
            }
        }
    }
}
