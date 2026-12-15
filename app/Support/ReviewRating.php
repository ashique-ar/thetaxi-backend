<?php

namespace App\Support;

final class ReviewRating
{
    public static function resolve(array $settings, ?string $provider): ?float
    {
        if ($provider === null || $provider === '') {
            return null;
        }

        $rating = $settings['review_rating'] ?? null;
        if (($rating === null || $rating === '') && $provider === 'tripadvisor') {
            $rating = $settings['tripadvisor_review'] ?? null;
        }

        if (!is_numeric($rating)) {
            return null;
        }

        $rating = (float) $rating;

        return $rating >= 0 && $rating <= 5 ? $rating : null;
    }
}
