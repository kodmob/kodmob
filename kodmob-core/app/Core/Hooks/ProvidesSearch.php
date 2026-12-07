<?php

namespace App\Core\Hooks;

use App\Core\Search\SearchProvider;

/**
 * Panel aramasına katkı (üst çubuk; Core\Search\SearchRegistry).
 */
interface ProvidesSearch
{
    /**
     * @return list<SearchProvider>
     */
    public function search(): array;
}
