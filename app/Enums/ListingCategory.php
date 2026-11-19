<?php

declare(strict_types=1);

namespace App\Enums;

/** Mirrors the category chips in the discovery screens. */
enum ListingCategory: string
{
    case RyokanHeritage = 'ryokan_heritage';
    case PrivateVilla = 'private_villa';
    case UrbanPenthouse = 'urban_penthouse';
    case ModernLoft = 'modern_loft';
    case Cabin = 'cabin';
    case Beachfront = 'beachfront';
    case WorkationReady = 'workation_ready';
}
