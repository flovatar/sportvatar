<?php

namespace Tests\Feature;

use App\Http\Middleware\ThrottleRequestsPerRoute;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * EVM-A (2026-11): ERC-721 tokenURI JSON documents behind the Cadence EVMBridgedMetadata views
 * (/sportvatars/json/{id}, /sportbits/json/{id}) + collection contractURI (/evm/collections/{slug}.json). In-memory SQLite.
 */
class EvmMetadataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'app.url' => 'https://testnet.sportvatar.com',
            'render.legacy_fallback' => false,
            'render.public_url' => 'https://images.sportvatar.com',
            'evm.fee_recipient' => null,
        ]);
        DB::purge();
        $this->withoutMiddleware(ThrottleRequestsPerRoute::class);
        $this->schema();
        $this->seed_();
    }

    private function schema(): void
    {
        Schema::create('sportvatar_series', function (Blueprint $t) {
            $t->id(); $t->string('name')->nullable(); $t->json('layers')->nullable(); $t->json('colors')->nullable();
            $t->unsignedBigInteger('flow_id')->nullable(); $t->json('flow_metadata')->nullable(); $t->timestamps();
        });
        Schema::create('sportvatar_templates', function (Blueprint $t) {
            $t->id(); $t->string('name')->nullable(); $t->text('description')->nullable(); $t->integer('layer')->nullable();
            $t->string('rarity')->nullable(); $t->string('sport')->nullable(); $t->longText('svg')->nullable();
            $t->unsignedBigInteger('sportvatar_series_id')->nullable(); $t->unsignedBigInteger('flow_id')->nullable(); $t->json('flow_metadata')->nullable(); $t->timestamps();
        });
        Schema::create('sportvatars', function (Blueprint $t) {
            $t->id(); $t->integer('mint')->nullable(); $t->string('name')->nullable(); $t->unsignedBigInteger('sportvatar_series_id')->nullable();
            $t->longText('svg')->nullable(); $t->unsignedBigInteger('flow_id')->nullable(); $t->string('rarity')->nullable(); $t->integer('ability')->nullable();
            $t->string('flow_address')->nullable(); $t->json('flow_metadata')->nullable(); $t->timestamps();
        });
        Schema::create('sportbits', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('sportvatar_template_id')->nullable(); $t->unsignedBigInteger('flow_id')->nullable();
            $t->string('flow_address')->nullable(); $t->json('flow_metadata')->nullable(); $t->integer('mint')->nullable();
            $t->boolean('destroyed')->default(0); $t->boolean('packed')->default(0); $t->timestamps();
        });
        Schema::create('rendered_images', function (Blueprint $t) {
            $t->id(); $t->string('item_type'); $t->unsignedBigInteger('flow_id'); $t->string('hash')->nullable(); $t->string('path')->nullable();
            $t->string('source')->nullable(); $t->boolean('animated')->default(0); $t->json('variants')->nullable(); $t->text('error')->nullable();
            $t->timestamp('rendered_at')->nullable(); $t->timestamps();
        });
    }

    private function seed_(): void
    {
        DB::table('sportvatar_series')->insert(['id' => 1, 'flow_id' => 1, 'name' => 'Sportvatar', 'layers' => json_encode([
            '2' => ['id' => '2', 'name' => 'body'], '6' => ['id' => '6', 'name' => 'facialHair'], '13' => ['id' => '13', 'name' => 'numbers'],
        ])]);
        DB::table('sportvatar_templates')->insert([
            ['id' => 1, 'flow_id' => 62, 'name' => 'Light Brown', 'layer' => 2, 'rarity' => 'common', 'sport' => 'general', 'sportvatar_series_id' => 1, 'description' => null],
            ['id' => 2, 'flow_id' => 70, 'name' => 'Circle Beard Black', 'layer' => 6, 'rarity' => 'epic', 'sport' => 'general', 'sportvatar_series_id' => 1, 'description' => null],
            ['id' => 3, 'flow_id' => 600, 'name' => 'Number 3', 'layer' => 13, 'rarity' => 'rare', 'sport' => 'general', 'sportvatar_series_id' => 1, 'description' => null],
            ['id' => 4, 'flow_id' => 2, 'name' => 'Sport Flame', 'layer' => 0, 'rarity' => 'legendary', 'sport' => 'general', 'sportvatar_series_id' => 1, 'description' => 'Boosts a Sportvatar.'],
        ]);
        DB::table('sportvatars')->insert(['flow_id' => 1, 'mint' => 1, 'name' => '', 'rarity' => 'rare', 'ability' => 24, 'svg' => '<svg>big</svg>',
            'flow_address' => '0xe623cb33adb05dba',
            'flow_metadata' => json_encode(['id' => '1', 'mint' => '1', 'name' => '', 'rarity' => 'rare', 'series' => '1', 'svg' => '<svg>big</svg>',
                'stats' => ['power' => '2', 'mental strength' => '9'], 'combination' => 'S1-L2_62', 'creatorAddress' => '0xe623cb33adb05dba',
                'layers' => ['2' => ['type' => 'UInt64', 'value' => '62'], '6' => ['type' => 'UInt64', 'value' => '70'], '13' => ['type' => 'UInt64', 'value' => '600'], '9' => null]])]);
        DB::table('sportbits')->insert(['flow_id' => 5, 'sportvatar_template_id' => 4, 'mint' => 3, 'flow_metadata' => json_encode(['id' => '5', 'mint' => '3', 'templateId' => '2'])]);
        DB::table('rendered_images')->insert(['item_type' => 'sportvatar', 'flow_id' => 1, 'hash' => 'abc', 'path' => 'sportvatar/r/1/abc-b',
            'source' => 'browser', 'variants' => json_encode(['full.png', 'og.jpg']), 'rendered_at' => now()]);
    }

    public function test_sportvatar_token_uri_json(): void
    {
        $r = $this->getJson('/sportvatars/json/1')->assertOk();
        $r->assertJsonPath('name', 'Sportvatar #1')
            ->assertJsonPath('image', 'https://images.sportvatar.com/sportvatar/r/1/abc-b/full.png')
            ->assertJsonPath('external_url', 'https://testnet.sportvatar.com/sportvatars/1')
            ->assertJsonPath('properties.cadence_id', 1);
        $attrs = collect($r->json('attributes'))->pluck('value', 'trait_type');
        $this->assertSame('Light Brown', $attrs['Body']);
        $this->assertSame('Circle Beard Black', $attrs['Facial Hair']);
        $this->assertSame('Epic', $attrs['Facial Hair rarity']);
        $this->assertSame('Number 3', $attrs['Numbers']);
        $this->assertArrayNotHasKey('Numbers rarity', $attrs->all());
        $this->assertSame('Rare', $attrs['Rarity']);
        $this->assertSame(9, $attrs['Mental Strength']);
        $this->assertSame(24, $attrs['Ability']);
        $this->assertSame(1, $attrs['Series']);
        $this->assertStringNotContainsString('<svg', $r->getContent());
        $this->assertSame('*', $r->headers->get('Access-Control-Allow-Origin'));
        $this->assertSame([], $r->headers->getCookies());
    }

    public function test_svg_fallback_without_render(): void
    {
        DB::table('sportvatars')->insert(['flow_id' => 2, 'name' => 'Rocky', 'flow_metadata' => json_encode(['id' => '2', 'name' => 'Rocky', 'series' => '1', 'layers' => []])]);
        $this->getJson('/sportvatars/json/2')->assertOk()->assertJsonPath('name', 'Rocky · Sportvatar #2')
            ->assertJsonPath('image', 'https://testnet.sportvatar.com/api/image/2');
    }

    public function test_sportbit_token_uri_json(): void
    {
        $r = $this->getJson('/sportbits/json/5')->assertOk()
            ->assertJsonPath('name', 'Sport Flame · Sportbit #5')
            ->assertJsonPath('image', 'https://testnet.sportvatar.com/api/image/template/2')
            ->assertJsonPath('external_url', 'https://testnet.sportvatar.com/components/5')
            ->assertJsonPath('properties.template_id', 2);
        $attrs = collect($r->json('attributes'))->pluck('value', 'trait_type');
        $this->assertSame('Flame', $attrs['Category']);
        $this->assertSame('Legendary', $attrs['Rarity']);
        $this->assertSame(3, $attrs['Mint']);
        $this->assertArrayNotHasKey('Sport', $attrs->all());
    }

    public function test_unknown_items_404_json(): void
    {
        $this->getJson('/sportvatars/json/999')->assertNotFound()->assertJsonPath('error', 'not found');
        $this->getJson('/sportbits/json/999')->assertNotFound()->assertJsonPath('error', 'not found');
        $this->get('/sportvatars/json/abc')->assertNotFound();
    }

    public function test_collection_contract_uri(): void
    {
        $r = $this->getJson('/evm/collections/sportvatars.json')->assertOk()
            ->assertJsonPath('name', 'Sportvatar')->assertJsonPath('symbol', 'SPTV')
            ->assertJsonPath('seller_fee_basis_points', 500)
            ->assertJsonPath('external_link', 'https://testnet.sportvatar.com/')
            ->assertJsonPath('cadence_type', config('evm.collections.sportvatars.type'));
        $this->assertArrayNotHasKey('fee_recipient', $r->json());
        $this->getJson('/evm/collections/sportbits.json')->assertOk()->assertJsonPath('symbol', 'SPTB');
        $this->getJson('/evm/collections/nope.json')->assertNotFound();

        config(['evm.fee_recipient' => '0x00000000000000000000000231d8d3f0a1c2e3b4']);
        $this->getJson('/evm/collections/sportbits.json')->assertJsonPath('fee_recipient', '0x00000000000000000000000231d8d3f0a1c2e3b4');
    }
}
