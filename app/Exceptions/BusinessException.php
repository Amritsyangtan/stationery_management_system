<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * प्रयोगकर्तालाई सिधै देखाउन मिल्ने व्यापारिक नियमको त्रुटि (जस्तै: stock पुगेन)।
 * Service ले throw गर्छ, Filament ले Notification मा देखाउँछ।
 */
class BusinessException extends RuntimeException
{
}
