<?php

namespace App\Support;

/**
 * Shared regex patterns for Iranian contact, identity and bank fields.
 *
 * Usage in a FormRequest rule list: `'regex:'.IranianFormats::PHONE`.
 */
class IranianFormats
{
    public const MOBILE = '/^09\d{9}$/';

    public const PHONE = '/^(09\d{9}|0\d{9,10})$/';

    public const LANDLINE = '/^0\d{9,10}$/';

    public const EXTENSION = '/^\d{1,5}$/';

    public const NATIONAL_ID = '/^\d{11}$/';

    public const NATIONAL_CODE = '/^\d{10}$/';

    public const NATIONAL_ID_OR_CODE = '/^\d{10,11}$/';

    public const ECONOMIC_CODE = '/^\d{1,14}$/';

    public const POSTAL_CODE = '/^\d{10}$/';

    public const BANK_ACCOUNT = '/^\d{1,16}$/';

    public const BANK_CARD = '/^\d{16}$/';

    public const SHEBA = '/^IR\d{24}$/';
}
