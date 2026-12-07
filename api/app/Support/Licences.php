<?php

namespace App\Support;

use App\Http\Controllers\Api\V1\Public\SiteSettingKeys;
use App\Models\SiteSetting;

/**
 * The agency's registration numbers (docs/licence-numbers.md): the site setting `licences`, edited in Admin → Site
 * settings → Licences, `{ civilAviation: { number, enabled }, iata: { number, enabled } }`. A number is printed — on
 * invoices, quotations, slips, brochures and the website — only while its switch is on and it is filled in; otherwise
 * it is left out with its label. Before 2026-12-08 the Civil Aviation number was the plain setting `civilAviationNo`,
 * always printed; the migration moved it here, switched on.
 */
final class Licences
{
    public const KINDS = ['civilAviation', 'iata'];

    /** @return array{civilAviation: array{number: string|null, enabled: bool}, iata: array{number: string|null, enabled: bool}} */
    public static function settings(): array
    {
        return self::normalize(SiteSetting::get(SiteSettingKeys::LICENCES, []));
    }

    /**
     * The numbers to print: each null while switched off or empty.
     *
     * @return array{civilAviation: string|null, iata: string|null}
     */
    public static function shown(): array
    {
        $settings = self::settings();

        return collect(self::KINDS)->mapWithKeys(fn (string $kind) => [
            $kind => $settings[$kind]['enabled'] && $settings[$kind]['number'] !== null ? $settings[$kind]['number'] : null,
        ])->all();
    }

    /**
     * Only the known fields: a number trimmed (an IATA code kept as its digits), empty as null; a switch as a true boolean.
     *
     * @return array{civilAviation: array{number: string|null, enabled: bool}, iata: array{number: string|null, enabled: bool}}
     */
    public static function normalize(mixed $value): array
    {
        $value = is_array($value) ? $value : [];

        return collect(self::KINDS)->mapWithKeys(function (string $kind) use ($value) {
            $number = trim((string) ($value[$kind]['number'] ?? ''));
            if ($kind === 'iata') {
                $number = preg_replace('/[\s-]+/', '', $number) ?? '';
            }

            return [$kind => [
                'number' => $number === '' ? null : $number,
                'enabled' => filter_var($value[$kind]['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ]];
        })->all();
    }

    /** What a stored brochure depends on: a number switched off or changed prints a new one. */
    public static function fingerprint(): string
    {
        return implode(',', array_map(fn (?string $number) => (string) $number, self::shown()));
    }
}
