<?php

/*
 * Flow EVM / cross-VM bridge metadata (EVM-A, 2026-11). Mirrors flovatar-web config/evm.php: everything derives from
 * FLOW_NETWORK so the same code serves testnet.sportvatar.com and sportvatar.com. The Cadence contracts' EVMBridgedMetadata
 * views point at {host}/sportvatars/json/{id}, /sportbits/json/{id} and /evm/collections/{slug}.json (getEVMHost():
 * https://sportvatar.com on 0xca5c31c0c03e11be, https://testnet.sportvatar.com elsewhere).
 */
$network = env('FLOW_NETWORK', 'emulator');
$mainnet = $network === 'mainnet';
$spv = env('MIX_CONTRACT_FLOW') ?: ($mainnet ? '0xca5c31c0c03e11be' : '0xc80df59e5354ca8a');
$id = fn ($addr, $name) => 'A.'.preg_replace('/^0x/', '', $addr).'.'.$name.'.NFT';

return [
    'network' => $network,
    'chain_id' => $mainnet ? 747 : 545,
    'royalty_bps' => 500,
    // Cadence royalty receiver of both contracts (Sportvatar marketplace cut + Sportbit 5%): the contract account's
    // /public/flowTokenReceiver. An EVM fee_recipient (20-byte address, e.g. that account's COA) is only published
    // once configured: the account has no COA today.
    'royalty_receiver_cadence' => $spv,
    'fee_recipient' => env('EVM_FEE_RECIPIENT') ?: null,
    // keyed by the slug used in /evm/collections/{slug}.json
    'collections' => [
        'sportvatars' => ['type' => $id($spv, 'Sportvatar'), 'name' => 'Sportvatar', 'symbol' => 'SPTV', 'json' => 'sportvatars/json'],
        'sportbits' => ['type' => $id($spv, 'Sportbit'), 'name' => 'Sportbit', 'symbol' => 'SPTB', 'json' => 'sportbits/json'],
    ],
];
