<?php
declare(strict_types=1);

namespace Pereval\Bundle\Command;

use Pereval\ApiException;
use Pereval\Client;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class CheckCommand extends Command
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
        parent::__construct('pereval:check');
    }

    protected function configure(): void
    {
        $this->setDescription('Check Pereval credentials and protocol without changing data')
            ->addOption('expect', null, InputOption::VALUE_REQUIRED, 'Expected mode: sandbox or live');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $expected = $input->getOption('expect');
        if ($expected !== null && !in_array($expected, ['sandbox', 'live'], true)) {
            $output->writeln('<error>Use --expect=sandbox or --expect=live.</error>');
            return 2;
        }
        try {
            $caps = $this->client->capabilities->get();
        } catch (ApiException $e) {
            $output->writeln(sprintf('<error>Pereval returned HTTP %d.</error>', $e->getCode()));
            return 1;
        } catch (\Exception $e) {
            $output->writeln('<error>Could not read Pereval capabilities. Check connectivity and configuration.</error>');
            return 1;
        }
        $mode = $caps['mode'] ?? null;
        $version = $caps['protocol_version'] ?? null;
        if (!in_array($mode, ['sandbox', 'live'], true) || !is_string($version)
            || !preg_match('/^\d+\.\d+\.\d+$/D', $version)) {
            $output->writeln('<error>Unexpected Pereval capabilities.</error>');
            return 1;
        }
        $output->writeln(sprintf('Pereval | %s | protocol %s', $mode, $version));
        if ($expected !== null && $expected !== $mode) {
            $output->writeln('<error>Partner mode does not match the expected mode.</error>');
            return 1;
        }
        return 0;
    }
}
