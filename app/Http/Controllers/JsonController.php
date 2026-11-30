<?php

namespace App\Http\Controllers;

use App\Support\EvmMetadata;
use Illuminate\Http\JsonResponse;

/**
 * Public NFT metadata JSON = the ERC-721 tokenURI documents for Flow EVM (EVM-A 2026-11). The Cadence contracts'
 * EVMBridgedMetadata view points here. See App\Support\EvmMetadata for the format (same as flovatar-web).
 * Edge-cacheable (PublicCache lists these paths); 404 JSON when the item is unknown to the indexer.
 */
class JsonController extends Controller
{
    protected function out(?array $data): JsonResponse
    {
        if ($data === null) {
            return response()->json(['error' => 'not found'], 404);
        }

        return response()->json($data, 200, ['Access-Control-Allow-Origin' => '*'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function sportvatar($sportvatarId)
    {
        return $this->out(EvmMetadata::sportvatar((int) $sportvatarId));
    }

    public function sportbit($sportbitId)
    {
        return $this->out(EvmMetadata::sportbit((int) $sportbitId));
    }

    public function evmCollection($slug)
    {
        return $this->out(EvmMetadata::collection((string) $slug));
    }
}
