<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http\Request;

use App\Sales\Application\Command\ProcessPurchase\ProcessPurchaseCommand;
use App\Sales\Domain\ValueObject\PurchaseReference;
use DateTimeImmutable;
use DomainException;
use stdClass;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PurchaseRequest
{
    /** @param array<string, mixed> $data */
    private function __construct(
        #[Assert\Collection(fields: [
            'reference' => [new Assert\NotNull(), new Assert\Type('string')],
            'discount_amount' => [new Assert\NotNull(), new Assert\Type('string')],
            'total_amount' => [new Assert\NotNull(), new Assert\Type('string')],
            'purchased_at' => [new Assert\NotNull(), new Assert\Type('string')],
            'notes' => new Assert\Optional([new Assert\Type('string')]),
            'customer' => new Assert\Collection(fields: [
                'name' => [new Assert\NotNull(), new Assert\Type('string')],
                'email' => [new Assert\NotNull(), new Assert\Type('string')],
                'cpf' => [new Assert\NotNull(), new Assert\Type('string')],
            ]),
            'items' => new Assert\All([
                new Assert\Collection(fields: [
                    'name' => [new Assert\NotNull(), new Assert\Type('string')],
                    'quantity' => [new Assert\NotNull(), new Assert\Type('integer')],
                    'unit_price' => [new Assert\NotNull(), new Assert\Type('string')],
                ]),
            ]),
        ])]
        private array $data,
    ) {
    }

    public static function fromJson(string $json): self
    {
        $body = json_decode($json, flags: JSON_THROW_ON_ERROR);
        if (!$body instanceof stdClass || !($body->customer ?? null) instanceof stdClass || !is_array($body->items ?? null)) {
            throw new DomainException('Expected a customer object and an array of items.');
        }

        $data = get_object_vars($body);
        $data['customer'] = get_object_vars($body->customer);
        $data['items'] = array_map(self::item(...), $body->items);

        return new self($data);
    }

    /** @return array<string, mixed> */
    private static function item(mixed $item): array
    {
        if (!$item instanceof stdClass) {
            throw new DomainException('Each item must be an object.');
        }

        return get_object_vars($item);
    }

    public function toCommand(): ProcessPurchaseCommand
    {
        return new ProcessPurchaseCommand(
            new PurchaseReference($this->data['reference']),
            $this->data['customer'],
            $this->data['items'],
            $this->data['discount_amount'],
            $this->data['total_amount'],
            $this->purchasedAt($this->data['purchased_at']),
            $this->data['notes'] ?? null,
        );
    }

    private function purchasedAt(string $value): DateTimeImmutable
    {
        if (!preg_match('/\A(?!0000)\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:0\d|1[0-3]):[0-5]\d|[+-]14:00)\z/', $value)) {
            throw new DomainException('Expected an ISO 8601 purchase timestamp with a timezone.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);
        if ($date === false || DateTimeImmutable::getLastErrors() !== false) {
            throw new DomainException('Invalid purchase date.');
        }

        return $date;
    }
}
