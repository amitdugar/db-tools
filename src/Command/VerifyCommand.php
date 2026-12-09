<?php

declare(strict_types=1);

namespace DbTools\Command;

use DbTools\Config\ProfilesConfig;
use DbTools\Service\RuntimeInterface;
use LogicException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'verify', description: 'Verify backup archives or directory contents')]
final class VerifyCommand extends Command
{
    public function __construct(private readonly RuntimeInterface $runtime, private readonly ?ProfilesConfig $config = null)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('target', InputArgument::REQUIRED, 'Path to archive file or directory to verify')
            ->addOption('password', null, InputOption::VALUE_OPTIONAL, 'Full encryption password if required')
            ->addOption('db-password', null, InputOption::VALUE_OPTIONAL, 'Database password (used to derive encryption password from filename). Defaults to DBTOOLS_PASSWORD, then the profile\'s password')
            ->addOption('profile', null, InputOption::VALUE_REQUIRED, 'Profile name to use (or DBTOOLS_PROFILE)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $options = [
            'target' => (string) $input->getArgument('target'),
            'password' => $input->getOption('password'),
            'db_password' => $this->dbPassword($input),
        ];

        try {
            $this->runtime->verifyService()->verify($options);
            $output->writeln('<info>Verification succeeded</info>');
            return Command::SUCCESS;
        } catch (LogicException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
    }

    /**
     * The password an archive's encryption password is derived from: --db-password,
     * then DBTOOLS_PASSWORD, then the profile's password. The last two keep the
     * password out of the process list and the shell history.
     */
    private function dbPassword(InputInterface $input): ?string
    {
        $given = $input->getOption('db-password');
        if ($given !== null) {
            return (string) $given;
        }
        $env = getenv('DBTOOLS_PASSWORD');
        if ($env !== false && $env !== '') {
            return $env;
        }
        $name = $input->getOption('profile');
        if ($name === null) {
            $env = getenv('DBTOOLS_PROFILE');
            $name = $env !== false && $env !== '' ? $env : $this->config?->defaultProfile();
        }
        return $this->config?->getProfile($name === null ? null : (string) $name)?->password;
    }
}
