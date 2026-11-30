<?php

namespace App\Support;

use App\Models\Sportbit;
use App\Models\Sportvatar;
use App\Models\SportvatarSeries;
use App\Models\SportvatarTemplate;

/**
 * ERC-721 metadata JSON (OpenSea / EIP-721 metadata standard) for Sportvatar NFTs bridged to Flow EVM (EVM-A, 2026-11).
 * Same format as flovatar-web App\Support\EvmMetadata.
 *
 * These are the documents behind tokenURI(): the Cadence contracts' EVMBridgedMetadata view points to
 * {host}/sportvatars/json/{id} and /sportbits/json/{id} (the bridge copies that URI into the ERC-721 when an item is
 * bridged). Collection-level contractURI: /evm/collections/{slug}.json.
 * Output: name, description, image, external_url, attributes[{trait_type, value}], plus a small `properties` block.
 * Never includes SVG strings (images are URLs) so responses stay small and edge-cacheable.
 */
class EvmMetadata
{
    public const DESCRIPTION = 'Sportvatar is the next generation of composable and customizable Digital Collectibles, born on the Flow blockchain. '
        .'This item lives in Cadence and was moved to Flow EVM through the official Flow VM bridge; it can be bridged back at any time.';

    protected static function site(string $path = ''): string
    {
        return rtrim(config('app.url'), '/').'/'.ltrim($path, '/');
    }

    /** Best static PNG render (R2, or the legacy CDN export on prod), else the live SVG endpoint of this site. */
    protected static function image(string $type, int $flowId, string $svgPath): string
    {
        return ItemImages::url($type, $flowId, 'full.png') ?? self::site($svgPath);
    }

    protected static function trait(string $type, $value, ?string $display = null): array
    {
        $t = ['trait_type' => $type, 'value' => $value];
        if ($display) {
            $t['display_type'] = $display;
        }

        return $t;
    }

    /** 'facialHair' -> 'Facial Hair' */
    protected static function label(string $name): string
    {
        return ucwords(trim(preg_replace('/(?<!^)[A-Z]/', ' $0', $name)));
    }

    /** layer number => label, from the series' layer definitions */
    protected static function layerNames(?SportvatarSeries $series): array
    {
        $out = [];
        foreach (collect($series?->layers ?? [])->all() as $k => $l) {
            $out[(string) $k] = self::label(is_array($l) ? ($l['name'] ?? ('Layer '.$k)) : (string) $l);
        }

        return $out;
    }

    protected static function series(int $flowId): ?SportvatarSeries
    {
        static $memo = [];

        return $memo[$flowId] ??= SportvatarSeries::where('flow_id', $flowId)->first(['id', 'name', 'layers', 'flow_id']);
    }

    public static function sportvatar(int $id): ?array
    {
        $s = Sportvatar::where('flow_id', $id)->first(['flow_id', 'name', 'mint', 'rarity', 'ability', 'flow_metadata']);
        if (! $s) {
            return null;
        }
        $m = collect($s->flow_metadata ?? []);
        $seriesId = (int) ($m->get('series') ?: 1);
        $layerNames = self::layerNames(self::series($seriesId));
        $layers = collect($m->get('layers', []))->map(fn ($v) => is_array($v) ? ($v['value'] ?? null) : $v)
            ->filter(fn ($v) => $v !== null && $v !== '' && (int) $v !== 0);
        $tpl = $layers->isEmpty() ? collect() : SportvatarTemplate::whereIn('flow_id', $layers->values()->map(fn ($v) => (int) $v)->all())
            ->get(['flow_id', 'name', 'rarity'])->keyBy('flow_id');
        $attrs = [];
        foreach ($layers->sortKeys(SORT_NUMERIC) as $layer => $tid) {
            $label = $layerNames[(string) $layer] ?? ('Layer '.$layer);
            $t = $tpl[(int) $tid] ?? null;
            $attrs[] = self::trait($label, $t?->name ?? ('#'.$tid));
            if ($t && in_array($t->rarity, ['rare', 'epic', 'legendary']) && $label !== 'Numbers') {
                $attrs[] = self::trait($label.' rarity', ucfirst($t->rarity));
            }
        }
        $rarity = $m->get('rarity') ?: $s->rarity;
        if ($rarity) {
            $attrs[] = self::trait('Rarity', ucfirst($rarity));
        }
        foreach (collect($m->get('stats', []))->all() as $stat => $v) {
            if (is_numeric($v)) {
                $attrs[] = self::trait(self::label((string) $stat), (int) $v, 'number');
            }
        }
        if ($s->ability) {
            $attrs[] = self::trait('Ability', (int) $s->ability, 'number');
        }
        $mint = $m->get('mint') ?: $s->mint;
        if ($mint) {
            $attrs[] = self::trait('Mint', (int) $mint, 'number');
        }
        $attrs[] = self::trait('Series', $seriesId, 'number');
        $name = trim((string) ($m->get('name') ?: $s->name));

        return [
            'name' => $name !== '' ? "{$name} · Sportvatar #{$id}" : "Sportvatar #{$id}",
            'description' => self::DESCRIPTION,
            'image' => self::image('sportvatar', $id, "api/image/{$id}"),
            'external_url' => self::site("sportvatars/{$id}"),
            'attributes' => $attrs,
            'properties' => ['collection' => 'Sportvatar', 'cadence_id' => $id, 'combination' => $m->get('combination'), 'creator' => $m->get('creatorAddress')],
        ];
    }

    public static function sportbit(int $id): ?array
    {
        $b = Sportbit::with('sportvatarTemplate:id,flow_id,name,description,layer,rarity,sport,sportvatar_series_id')
            ->where('flow_id', $id)->first(['id', 'flow_id', 'sportvatar_template_id', 'mint', 'flow_metadata']);
        if (! $b) {
            return null;
        }
        $t = $b->sportvatarTemplate;
        $tid = $t?->flow_id ?? (int) (collect($b->flow_metadata ?? [])->get('templateId'));
        $series = $t?->sportvatar_series_id ? SportvatarSeries::find($t->sportvatar_series_id, ['id', 'name', 'layers', 'flow_id']) : null;
        $category = null;
        if ($t) {
            $category = (int) $t->layer === 0 ? 'Flame' : (self::layerNames($series)[(string) $t->layer] ?? ('Layer '.$t->layer));
        }
        $attrs = array_values(array_filter([
            $category ? self::trait('Category', $category) : null,
            $t?->rarity ? self::trait('Rarity', ucfirst($t->rarity)) : null,
            ($t?->sport && $t->sport !== 'general') ? self::trait('Sport', ucfirst($t->sport)) : null,
            $series?->flow_id ? self::trait('Series', (int) $series->flow_id, 'number') : null,
            $b->mint ? self::trait('Mint', (int) $b->mint, 'number') : null,
        ]));

        return [
            'name' => ($t?->name ?: 'Sportbit').' · Sportbit #'.$id,
            'description' => trim(($t?->description ? $t->description.' ' : '')
                .'Sportbits are the accessories (and Sport Flames) used to build and customise Sportvatars. ').' '.self::DESCRIPTION,
            'image' => $tid ? self::image('template', $tid, "api/image/template/{$tid}") : self::site('images/logo-rounded.png'),
            'external_url' => self::site("components/{$id}"),
            'attributes' => $attrs,
            'properties' => ['collection' => 'Sportbit', 'cadence_id' => $id, 'template_id' => $tid ?: null],
        ];
    }

    /** contractURI document (OpenSea collection metadata) */
    public static function collection(string $slug): ?array
    {
        $c = config('evm.collections.'.$slug);
        if (! $c) {
            return null;
        }
        $out = [
            'name' => $c['name'],
            'symbol' => $c['symbol'],
            'description' => 'Sportvatar on Flow EVM: '.$c['name'].' items bridged from Cadence through the official Flow VM bridge. '
                .'Royalties: 5%.',
            'image' => self::site('images/logo-rounded.png'),
            'banner_image' => 'https://images.sportvatar.com/logo-horizontal.svg',
            'external_link' => self::site(),
            'seller_fee_basis_points' => (int) config('evm.royalty_bps'),
        ];
        if ($fee = config('evm.fee_recipient')) {
            $out['fee_recipient'] = $fee;
        }
        $out['cadence_type'] = $c['type'];
        $out['cadence_royalty_receiver'] = config('evm.royalty_receiver_cadence');

        return $out;
    }
}
