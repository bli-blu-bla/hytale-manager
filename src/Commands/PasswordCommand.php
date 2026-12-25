<?php

namespace App\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('password', 'Passwort für das Dashboard setzen (meldet alle Geräte ab)')]
class PasswordCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $password = $io->askHidden('Neues Passwort (mindestens 8 Zeichen)', function (?string $value) {
            if (mb_strlen((string) $value) < 8) {
                throw new \RuntimeException('Das Passwort ist zu kurz.');
            }
            return $value;
        });
        if ($io->askHidden('Passwort wiederholen') !== $password) {
            $io->error('Die Passwörter stimmen nicht überein.');
            return self::FAILURE;
        }
        password()->set($password);
        $io->success('Passwort gespeichert.');
        return self::SUCCESS;
    }
}
