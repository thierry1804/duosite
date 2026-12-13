<?php

namespace App\Command;

use App\Service\FacebookSyncService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:facebook:sync', description: 'Importe les publications de la page Facebook')]
class FacebookSyncCommand extends Command
{
    public function __construct(private readonly FacebookSyncService $facebook)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $result = $this->facebook->sync();
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            '%d nouvelle(s), %d mise(s) à jour, %d retirée(s) du site.',
            $result['added'],
            $result['updated'],
            $result['hidden'],
        ));

        return Command::SUCCESS;
    }
}
