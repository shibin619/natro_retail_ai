<?php
namespace App\Command;

use App\Crypto\SecretBox;
use App\Entity\SourceConfig;
use App\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Developer-only: source credentials never travel through the web UI or to devices. */
#[AsCommand(name: 'app:source:set', description: 'Set a tenant data source (demo|excel|rest|sql). The secret is encrypted before storage.')]
final class SourceSetCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly SecretBox $box) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('tenant-slug', InputArgument::REQUIRED)->addArgument('type', InputArgument::REQUIRED, 'demo|excel|rest|sql')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'rest: https base URL. sql: mysql:host=...;dbname=...;charset=utf8mb4')
            ->addOption('secret', null, InputOption::VALUE_REQUIRED, 'API key or read-only DB password')
            ->addOption('config', null, InputOption::VALUE_REQUIRED, 'JSON, e.g. {"user":"ro","mapping":{"table":"items","barcode":"bc","name":"nm"}}');
    }

    protected function execute(InputInterface $in, OutputInterface $out): int
    {
        $tenant = $this->em->getRepository(Tenant::class)->findOneBy(['slug' => $in->getArgument('tenant-slug')]);
        $type = (string) $in->getArgument('type');
        if (!$tenant instanceof Tenant || !in_array($type, ['demo', 'excel', 'rest', 'sql'], true)) { $out->writeln('<error>Unknown tenant or type.</error>'); return Command::FAILURE; }
        $config = json_decode((string) $in->getOption('config'), true) ?: [];
        foreach ($this->em->getRepository(SourceConfig::class)->findBy(['tenantId' => $tenant->getId()]) as $old) { $this->em->remove($old); }
        $secret = $in->getOption('secret');
        $this->em->persist(new SourceConfig((int) $tenant->getId(), $type, $in->getOption('url'), $secret ? $this->box->encrypt($secret) : null, $config));
        $this->em->flush();
        $out->writeln("Source for {$tenant->getSlug()} set to $type.");
        return Command::SUCCESS;
    }
}
