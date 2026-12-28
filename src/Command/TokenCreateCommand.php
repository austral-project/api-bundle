<?php

/*
 * This file is part of the Austral Api Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\ApiBundle\Command;

use Austral\ApiBundle\Security\ApiTokenIssuer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral Token Create Command: austral:api:token:create.
 *
 * Creates a preview token of the API, with the ApiTokenIssuer (the same rules as the module "API tokens" of the
 * admin). The token is shown once: only its SHA-256 is stored. The front-end sends it in the header
 * "Authorization: Bearer <token>" to read the content not published yet.
 *
 *   php bin/console austral:api:token:create "Next.js preview" --days=30
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TokenCreateCommand extends Command
{
  /**
   * TokenCreateCommand constructor
   *
   * @param ApiTokenIssuer $issuer
   */
  public function __construct(
    private readonly ApiTokenIssuer $issuer,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritDoc}
   */
  protected function configure(): void
  {
    $this
      ->setDescription('Creates a preview token of the API, shown once')
      ->addArgument('name', InputArgument::REQUIRED, 'Name of the token (the front-end that uses it)')
      ->addOption('days', null, InputOption::VALUE_REQUIRED, \sprintf('Days before the token expires, %d at most', ApiTokenIssuer::MAX_DAYS), (string) ApiTokenIssuer::DEFAULT_DAYS);
  }

  /**
   * {@inheritDoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);

    $days = $input->getOption('days');
    if (!\is_string($days) || 1 !== preg_match('/^[1-9]\d{0,5}$/D', $days) || !ApiTokenIssuer::isValidDays((int) $days))
    {
      $io->error(\sprintf('--days must be a number of days, from 1 to %d.', ApiTokenIssuer::MAX_DAYS));

      return Command::INVALID;
    }
    $name = $input->getArgument('name');
    $name = \is_string($name) ? trim($name) : '';
    if (!ApiTokenIssuer::isValidName($name))
    {
      $io->error(\sprintf('The name must contain from 1 to %d characters.', ApiTokenIssuer::NAME_MAX_LENGTH));

      return Command::INVALID;
    }

    $issued = $this->issuer->issue($name, (int) $days);

    $io->success(\sprintf('Token "%s" created, it expires on %s.', $issued->entity->getName(), $issued->entity->getExpiresAt()->format('Y-m-d H:i')));
    $io->writeln('Copy it now, it will not be shown again:');
    $io->newLine();
    $io->writeln($issued->token);
    $io->newLine();

    return Command::SUCCESS;
  }
}
