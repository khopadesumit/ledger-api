<?php

namespace App\Tests\Service;

use App\Entity\Account;
use App\Entity\LedgerTransaction;
use App\Service\TransferService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class TransferServiceTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private TransferService $transferService;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->transferService = self::getContainer()->get(TransferService::class);

        $this->entityManager->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS=0;');
        $this->entityManager->getConnection()->executeStatement('TRUNCATE TABLE ledger_transactions;');
        $this->entityManager->getConnection()->executeStatement('TRUNCATE TABLE accounts;');
        $this->entityManager->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS=1;');
    }

    public function testSuccessfulFundTransfer(): void
    {
        $accountA = new Account('acc-uuid-aaaa', 'USD', 10000);
        $accountB = new Account('acc-uuid-bbbb', 'USD', 5000);

        $this->entityManager->persist($accountA);
        $this->entityManager->persist($accountB);
        $this->entityManager->flush();

        $ledgerEntry = $this->transferService->executeTransfer('acc-uuid-aaaa', 'acc-uuid-bbbb', 3000, 'USD');

        $this->assertInstanceOf(LedgerTransaction::class, $ledgerEntry);
        $this->assertEquals(3000, $ledgerEntry->getAmount());

        $this->entityManager->clear();

        $refreshedA = $this->entityManager->find(Account::class, 'acc-uuid-aaaa');
        $refreshedB = $this->entityManager->find(Account::class, 'acc-uuid-bbbb');

        $this->assertEquals(7000, $refreshedA->getBalance(), 'Account A should have $70.00 left.');
        $this->assertEquals(8000, $refreshedB->getBalance(), 'Account B should now have $80.00.');
    }

    public function testInsufficientFundsThrowsExceptionAndRollsBack(): void
    {
        $accountA = new Account('acc-uuid-aaaa', 'USD', 1000);
        $accountB = new Account('acc-uuid-bbbb', 'USD', 5000);

        $this->entityManager->persist($accountA);
        $this->entityManager->persist($accountB);
        $this->entityManager->flush();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Insufficient funds.');

        try {
            $this->transferService->executeTransfer('acc-uuid-aaaa', 'acc-uuid-bbbb', 3000, 'USD');
        } finally {
            $this->entityManager->clear();

            $refreshedA = $this->entityManager->find(Account::class, 'acc-uuid-aaaa');
            $refreshedB = $this->entityManager->find(Account::class, 'acc-uuid-bbbb');

            $this->assertEquals(1000, $refreshedA->getBalance());
            $this->assertEquals(5000, $refreshedB->getBalance());
        }
    }
}
