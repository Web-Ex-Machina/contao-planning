<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use WEM\PlanningBundle\Cron\PlanningCron;

#[AsCommand('wem:planning:run-cron', 'Sends planning reminders and expires pending bookings.')]
class RunCronCommand extends Command
{
    public function __construct(private readonly PlanningCron $cron)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->cron->run(new \DateTimeImmutable());
        $output->writeln(\sprintf('Reminders: %d, expired: %d', $result['reminders'], $result['expired']));

        return Command::SUCCESS;
    }
}
