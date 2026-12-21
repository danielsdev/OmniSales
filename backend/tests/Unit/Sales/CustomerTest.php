<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sales;

use App\Sales\Domain\Model\Customer;
use App\Sales\Domain\ValueObject\Cpf;
use App\Sales\Domain\ValueObject\Email;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CustomerTest extends TestCase
{
    public function testNormalizesContactDetailsAndKeepsLeadingZeros(): void
    {
        $customer = new Customer('  Test Customer  ', new Email(' Test@example.invalid '), new Cpf('012.345.678-90'));

        self::assertSame('Test Customer', $customer->name);
        self::assertSame('Test@example.invalid', $customer->email->value);
        self::assertSame('01234567890', $customer->cpf->digits);
        self::assertEquals(new Cpf('01234567890'), $customer->cpf);
    }

    #[DataProvider('invalidCpfs')]
    public function testRejectsInvalidCpf(string $input): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Invalid CPF.');
        new Cpf($input);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidCpfs(): iterable
    {
        yield 'short' => ['1234567890'];
        yield 'repeated' => ['11111111111'];
        yield 'incorrect first check digit' => ['01234567880'];
        yield 'incorrect second check digit' => ['01234567891'];
        yield 'invalid punctuation' => ['012-345.678-90'];
        yield 'unexpected character' => ['x01234567890'];
    }

    public function testRejectsAnInvalidEmailWithoutEchoingInput(): void
    {
        try {
            new Email('invalid-address');
            self::fail('Expected an invalid email to be rejected.');
        } catch (DomainException $error) {
            self::assertSame('Invalid email address.', $error->getMessage());
        }
    }

    #[DataProvider('invalidNames')]
    public function testRejectsInvalidNames(string $name): void
    {
        $this->expectException(DomainException::class);
        new Customer($name, new Email('test@example.invalid'), new Cpf('12345678909'));
    }

    /** @return iterable<array{string}> */
    public static function invalidNames(): iterable
    {
        yield [" \t "];
        yield ["Test\0Customer"];
        yield [str_repeat('a', 256)];
    }
}
