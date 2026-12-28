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

use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\ApiBundle\EntityManager\ApiTokenEntityManager;
use Austral\ApiBundle\Security\ApiTokenIssuer;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral Token Revoke Command: austral:api:token:revoke.
 *
 * Revokes a preview token of the API, by its id (austral:api:token:list): the token is refused from now on (401), it
 * stays in the list as revoked.
 *
 *   php bin/console austral:api:token:revoke 0193a5c2-...
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TokenRevokeCommand extends Command
{
  /**
   * TokenRevokeCommand constructor
   *
   * @param ApiTokenEntityManager $tokens
   * @param ApiTokenIssuer        $issuer
   */
  public function __construct(
    private readonly ApiTokenEntityManager $tokens,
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
      ->setDescription('Revokes a preview token of the API')
      ->addArgument('id', InputArgument::REQUIRED, 'Id of the token (austral:api:token:list)');
  }

  /**
   * {@inheritDoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);

    $id = $input->getArgument('id');
    $token = \is_string($id) && '' !== $id ? $this->tokens->retrieveById($id) : null;
    if (!$token instanceof ApiTokenInterface)
    {
      $io->error(\sprintf('No API token "%s".', \is_string($id) ? $id : ''));

      return Command::FAILURE;
    }
    if (!$this->issuer->revoke($token))
    {
      $io->note(\sprintf('The token "%s" was already revoked on %s.', $token->getName(), $token->getRevokedAt()?->format('Y-m-d H:i')));

      return Command::SUCCESS;
    }
    $io->success(\sprintf('Token "%s" revoked.', $token->getName()));

    return Command::SUCCESS;
  }
}
