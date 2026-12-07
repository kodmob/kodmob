<?php

namespace App\Core\Hooks;

use App\Core\AiNative\CapabilityHandler;

/**
 * AI-Native yetenekler (Core\AiNative\CapabilityRegistry): Kodmob Remote manifesti, Jarvis sohbet araçları ve MCP
 * sunucusu buradan beslenir. Modül Araç Pazarı'ndan kapatıldığında yetenekleri de kalkar.
 */
interface ProvidesAiCapabilities
{
    /**
     * @return list<CapabilityHandler>
     */
    public function aiCapabilities(): array;
}
