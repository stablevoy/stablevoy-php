<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/** The steps one invoice went through, oldest first: created, what the payment page reported, the first payment seen and the outcome. */
final class CheckoutTrail
{
    /**
     * @param list<CheckoutTrailStep> $steps
     */
    public function __construct(
        public readonly string $invoiceId,
        public readonly array $steps,
    ) {}

    public static function fromFields(Fields $f): self
    {
        return new self($f->string('invoiceId'), $f->objects('steps', CheckoutTrailStep::fromFields(...)));
    }
}
