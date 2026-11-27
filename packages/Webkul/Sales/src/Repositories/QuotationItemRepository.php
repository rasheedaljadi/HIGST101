<?php

namespace Webkul\Sales\Repositories;

use Webkul\Core\Eloquent\Repository;

class QuotationItemRepository extends Repository
{
    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return 'Webkul\Sales\Contracts\QuotationItem';
    }
}
