<?php

declare(strict_types=1);

return [
    'owner' => ['enabled' => true, 'include_global' => false, 'auto_assign_on_create' => true],
    'registration' => ['approval_mode' => 'auto', 'default_commission_rate' => 0],
    'accounting' => ['single_payer_reference' => env('AFFILIATES_SINGLE_PAYER_REFERENCE')],
];
