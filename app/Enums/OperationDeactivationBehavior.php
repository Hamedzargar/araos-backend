<?php

namespace App\Enums;

enum OperationDeactivationBehavior: string
{
    case MarkBundlesOutOfStock = 'out_of_stock';
    case RemoveProductFromBundle = 'remove_product';
    case RemoveCustomizationLayer = 'remove_customization';
}
