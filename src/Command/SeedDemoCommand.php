<?php
namespace App\Command;

use App\Entity\Branch;
use App\Entity\SourceConfig;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:seed-demo', description: 'Create a demo tenant, branch, owner and the demo source')]
final class SeedDemoCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('owner-email', InputArgument::OPTIONAL, 'Owner login email', 'owner@example.com');
    }

    protected function execute(InputInterface $in, OutputInterface $out): int
    {
        $tenant = $this->em->getRepository(Tenant::class)->findOneBy(['slug' => 'demo']);
        if ($tenant instanceof Tenant) { $out->writeln('Demo tenant already exists.'); return Command::SUCCESS; }

        $tenant = new Tenant('Demo Supermarket', 'demo');
        $tenant->setSettings(['browserSpeech' => false, 'offlineLeaseHours' => 72]);
        $this->em->persist($tenant);
        $this->em->flush();

        $branch = new Branch((int) $tenant->getId(), 'Main', 'MAIN');
        $this->em->persist($branch);
        $this->em->flush();

        $this->em->persist(new User((int) $tenant->getId(), $branch->getId(), (string) $in->getArgument('owner-email'), User::OWNER));
        $this->em->persist(new SourceConfig((int) $tenant->getId(), 'demo'));
        $this->em->flush();
        $out->writeln('Seeded. Request a login code for '.$in->getArgument('owner-email').' (dev: see var/log/dev.log).');
        return Command::SUCCESS;
    }
}
