<?php

declare(strict_types=1);

namespace App\Sales\Domain\Model;

use App\Sales\Domain\ValueObject\Cpf;
use App\Sales\Domain\ValueObject\Email;
use DomainException;
use SensitiveParameter;

final readonly class Customer
{
    public string $name;

    public function __construct(
        #[SensitiveParameter] string $name,
        public Email $email,
        public Cpf $cpf,
    ) {
        $name = mb_trim($name);
        if (!preg_match('/\A[^\p{Cc}]{1,255}\z/u', $name)) {
            throw new DomainException('Invalid customer name.');
        }

        $this->name = $name;
    }
}
