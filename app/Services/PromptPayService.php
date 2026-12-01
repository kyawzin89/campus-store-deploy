<?php

namespace App\Services;

class PromptPayService
{
    /**
     * Generate a Bank of Thailand EMVCo Merchant-Presented Mode PromptPay QR payload.
     */
    public function generatePayload(float $amount, ?string $promptPayId = null): string
    {
        $target = preg_replace('/[^0-9]/', '', $promptPayId ?? config('services.promptpay.id', '0812345678'));

        if (strlen($target) >= 15) {
            $targetField = $this->tlv('03', substr($target, 0, 15));
        } elseif (strlen($target) === 13) {
            $targetField = $this->tlv('02', $target);
        } else {
            $normalizedMobile = str_starts_with($target, '0')
                ? '0066' . substr($target, 1)
                : (str_starts_with($target, '66') ? '00' . $target : '0066' . $target);
            $targetField = $this->tlv('01', substr($normalizedMobile, 0, 13));
        }

        $merchantInfo = $this->tlv('00', 'A000000677010111') . $targetField;

        $payload = '';
        $payload .= $this->tlv('00', '01');
        $payload .= $this->tlv('01', $amount > 0 ? '12' : '11');
        $payload .= $this->tlv('29', $merchantInfo);
        $payload .= $this->tlv('53', '764');

        if ($amount > 0) {
            $payload .= $this->tlv('54', number_format($amount, 2, '.', ''));
        }

        $payload .= $this->tlv('58', 'TH');
        $payload .= '6304';

        return $payload . $this->crc16($payload);
    }

    private function tlv(string $tag, string $value): string
    {
        $length = str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT);

        return $tag . $length . $value;
    }

    public function crc16(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);

        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($data[$i]) << 8);
            for ($j = 0; $j < 8; $j++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
