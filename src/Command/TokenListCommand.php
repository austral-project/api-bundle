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
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral Token List Command: austral:api:token:list.
 *
 * Lists the tokens of the API, the last created first: id, name, prefix, right, dates and state; never the token nor
 * its hash.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TokenListCommand extends Command
{
  /**
   * TokenListCommand constructor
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
    $this->setDescription('Lists the tokens of the API');
  }

  /**
   * {@inheritDoc}
   *
   * @throws \LogicException when the entity manager has no repository of tokens
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);

    $repository = $this->tokens->getRepository() ?? throw new \LogicException('The entity manager of the API tokens has no repository.');
    $now = $this->issuer->now();
    $rows = array_map(fn (ApiTokenInterface $token): array => [
      $token->getId(),
      $token->getName(),
      $token->getTokenPrefix().'…',
      $token->isPreview() ? 'published, drafts' : 'published',
      $token->getCreatedAt()->format('Y-m-d H:i'),
      $token->getExpiresAt()->format('Y-m-d H:i'),
      $token->getLastUsedAt()?->format('Y-m-d H:i') ?? '-',
      $this->issuer->state($token, $now),
    ], $repository->selectAllTokens());
    if ([] === $rows)
    {
      $io->note('No API token.');

      return Command::SUCCESS;
    }
    $io->table(['Id', 'Name', 'Token', 'Content', 'Created', 'Expires', 'Last used', 'State'], $rows);

    return Command::SUCCESS;
  }
}
