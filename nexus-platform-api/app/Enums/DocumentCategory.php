<?php

namespace App\Enums;

enum DocumentCategory: string
{
    case PitchDeck = 'pitch_deck';
    case Financial = 'financial';
    case Legal = 'legal';
    case MarketResearch = 'market_research';
    case Product = 'product';
    case Other = 'other';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $category): string => $category->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::PitchDeck => 'Pitch Deck',
            self::Financial => 'Financial',
            self::Legal => 'Legal',
            self::MarketResearch => 'Market Research',
            self::Product => 'Product',
            self::Other => 'Other',
        };
    }
}
