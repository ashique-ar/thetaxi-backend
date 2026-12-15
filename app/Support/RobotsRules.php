<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Validates per-installation robots.txt groups before they are stored or served.
 */
final class RobotsRules
{
    public const MAX_LENGTH = 5000;

    public static function normalize(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (!is_string($value) || strlen($value) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('Crawler rules must be text up to 5,000 characters.');
        }

        $lines = preg_split('/\r\n|\r|\n/', $value);
        $normalized = [];
        $hasUserAgent = false;
        $groupActive = false;
        $groupHasRules = false;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                $normalized[] = $line;
                $groupActive = false;
                $groupHasRules = false;
                continue;
            }

            if (str_starts_with($line, '#')) {
                $normalized[] = $line;
                continue;
            }

            if (strlen($line) > 2048) {
                throw new InvalidArgumentException('Each crawler rule must be 2,048 characters or fewer.');
            }

            if (preg_match('/^User-agent:\s*[A-Za-z0-9*._-]{1,128}$/i', $line)) {
                if ($groupActive && $groupHasRules) {
                    throw new InvalidArgumentException('Start each new User-agent group after a blank line.');
                }

                $groupActive = true;
                $hasUserAgent = true;
                $normalized[] = $line;
                continue;
            }

            if (preg_match('/^(Allow|Disallow):\s*(.*)$/i', $line, $matches)) {
                $path = $matches[2];
                $validPath = $path === ''
                    || (str_starts_with($path, '/') && !preg_match('/[\x00-\x20#]/', $path));

                if (!$hasUserAgent || !$groupActive || !$validPath) {
                    throw new InvalidArgumentException('Use User-agent groups followed by Allow or Disallow paths that start with /.');
                }

                $groupHasRules = true;
                $normalized[] = $line;
                continue;
            }

            throw new InvalidArgumentException('Only User-agent, Allow, and Disallow rules are supported.');
        }

        if (!$hasUserAgent && trim($value) !== '') {
            throw new InvalidArgumentException('Add at least one User-agent group before crawler rules.');
        }

        return implode("\n", $normalized);
    }
}
