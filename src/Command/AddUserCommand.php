<?php
namespace App\Command;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:user:add', description: 'Add a manager or staff user to a tenant (exactly one Owner per tenant)')]
final class AddUserCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('tenant-slug', InputArgument::REQUIRED)->addArgument('email', InputArgument::REQUIRED)
            ->addArgument('role', InputArgument::REQUIRED, 'manager|staff');
    }

    protected function execute(InputInterface $in, OutputInterface $out): int
    {
        $tenant = $this->em->getRepository(Tenant::class)->findOneBy(['slug' => $in->getArgument('tenant-slug')]);
        $role = ['manager' => User::MANAGER, 'staff' => User::STAFF][$in->getArgument('role')] ?? null;
        if (!$tenant instanceof Tenant || $role === null) {
            $out->writeln('<error>Unknown tenant, or role is not manager|staff (the Owner is created by seeding).</error>');
            return Command::FAILURE;
        }
        $this->em->persist(new User((int) $tenant->getId(), null, (string) $in->getArgument('email'), $role));
        $this->em->flush();
        $out->writeln('User added.');
        return Command::SUCCESS;
    }
}
