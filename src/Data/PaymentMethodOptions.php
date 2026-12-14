<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use BackedEnum;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;

final readonly class PaymentMethodOptions extends DataObject
{
    /**
     * Create a new payment method options instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes = [],
        public ?CardOptions $card = null,
        public ?BdoInstallmentOptions $bdoInstallment = null,
    ) {
        $cardArray = $card?->toArray();
        $bdoArray = $bdoInstallment?->toArray();

        $synced = array_filter([
            'card' => $cardArray !== null && $cardArray !== [] ? $cardArray : null,
            'bdo_installment' => $bdoArray !== null && $bdoArray !== [] ? $bdoArray : null,
        ], fn (mixed $value): bool => $value !== null);

        parent::__construct($attributes === [] ? $synced : $attributes + $synced);
    }

    /**
     * Create a typed payment method options value object for sending to the PayRex API.
     *
     * @param  CardOptions|array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}|null  $card
     * @param  BdoInstallmentOptions|array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}|null  $bdoInstallment
     */
    public static function make(
        CardOptions|array|null $card = null,
        BdoInstallmentOptions|array|null $bdoInstallment = null,
    ): self {
        return new self(
            card: is_array($card) ? ($card !== [] ? CardOptions::from(self::normalizeCardInput($card)) : null) : $card,
            bdoInstallment: is_array($bdoInstallment) ? ($bdoInstallment !== [] ? BdoInstallmentOptions::from(self::normalizeBdoInstallmentInput($bdoInstallment)) : null) : $bdoInstallment,
        );
    }

    /**
     * Create a new instance from an array of API attributes.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            card: self::castObject($attributes, 'card', CardOptions::class),
            bdoInstallment: self::castObject($attributes, 'bdo_installment', BdoInstallmentOptions::class),
        );
    }

    /**
     * Normalize write-side payment method options arrays (expanding enums and nested DataObjects to API wire values).
     *
     * @internal Shared with PaymentSettings::make().
     *
     * @param  array<array-key, mixed>  $attributes
     * @return array<array-key, mixed>
     */
    public static function normalizeInput(array $attributes): array
    {
        if (array_key_exists('card', $attributes)) {
            $card = $attributes['card'];

            if ($card instanceof CardOptions) {
                $attributes['card'] = $card->toArray();
            } elseif (is_array($card)) {
                $attributes['card'] = self::normalizeCardInput($card);
            }
        }

        if (array_key_exists('bdo_installment', $attributes)) {
            $bdo = $attributes['bdo_installment'];

            if ($bdo instanceof BdoInstallmentOptions) {
                $attributes['bdo_installment'] = $bdo->toArray();
            } elseif (is_array($bdo)) {
                $attributes['bdo_installment'] = self::normalizeBdoInstallmentInput($bdo);
            }
        }

        return $attributes;
    }

    /**
     * Normalize write-side card option values into API wire primitives.
     *
     * @param  array<array-key, mixed>  $card
     * @return array<array-key, mixed>
     */
    protected static function normalizeCardInput(array $card): array
    {
        if (isset($card['capture_type']) && $card['capture_type'] instanceof BackedEnum) {
            $card['capture_type'] = $card['capture_type']->value;
        }

        if (isset($card['allowed_bins']) && is_array($card['allowed_bins'])) {
            $card['allowed_bins'] = array_values($card['allowed_bins']);
        }

        if (isset($card['allowed_funding']) && is_array($card['allowed_funding'])) {
            $card['allowed_funding'] = array_values($card['allowed_funding']);
        }

        return $card;
    }

    /**
     * Normalize write-side BDO installment option values into API wire primitives.
     *
     * @param  array<array-key, mixed>  $bdo
     * @return array<array-key, mixed>
     */
    protected static function normalizeBdoInstallmentInput(array $bdo): array
    {
        if (isset($bdo['installment_types']) && is_array($bdo['installment_types'])) {
            $bdo['installment_types'] = array_values(array_map(
                static fn (mixed $type): mixed => $type instanceof BackedEnum ? $type->value : $type,
                $bdo['installment_types'],
            ));
        }

        if (isset($bdo['payment_terms']) && is_array($bdo['payment_terms'])) {
            $bdo['payment_terms'] = array_values(array_map(
                static fn (mixed $term): mixed => self::toInt($term) ?? $term,
                $bdo['payment_terms'],
            ));
        }

        return $bdo;
    }
}
