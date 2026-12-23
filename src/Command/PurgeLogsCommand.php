<?php
namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Voice transcripts are personal data: blank them after the retention period (default 7 days). Run daily from cron. */
#[AsCommand(name: 'app:purge-logs', description: 'Remove voice transcripts older than the retention period and expired login codes')]
final class PurgeLogsCommand extends Command
{
    public function __construct(private readonly Connection $db) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addOption('voice-days', null, InputOption::VALUE_REQUIRED, 'Days to keep voice transcripts (0-90)', '7');
    }

    protected function execute(InputInterface $in, OutputInterface $out): int
    {
        $days = max(0, min(90, (int) $in->getOption('voice-days')));
        $cut = (new \DateTimeImmutable("-$days days"))->format('Y-m-d H:i:s');
        $a = $this->db->executeStatement("UPDATE search_log SET query_text = '' WHERE via = 'voice' AND query_text <> '' AND created_at < ?", [$cut]);
        $b = $this->db->executeStatement('DELETE FROM login_otp WHERE expires_at < ?', [(new \DateTimeImmutable('-1 day'))->format('Y-m-d H:i:s')]);
        $out->writeln("Voice transcripts cleared: $a. Expired login codes removed: $b.");
        return Command::SUCCESS;
    }
}
