<?php

namespace App\Helper;

class SwipeCard
{
    public const PADLENGTH = 8;

    /** Values found in .env.dist, now or in the past, and in the parameters.yml.dist of 1.47. */
    private const EXAMPLE_SECRETS = ['', '<change-me>', 'SwipeSecretToEncryptNumberInUrl', 'ThisTokenIsNotSoSecretChangeIt'];

    private string $swipeCardSecret;

    public function __construct(string $swipeCardSecret)
    {
        $this->swipeCardSecret = $swipeCardSecret;
    }

    /**
     * Whether SWIPE_CARD_SECRET is still an example value. The application
     * works with it all the same: another key would make the QR codes already
     * printed on the badges unusable, so changing it is up to the cooperative.
     */
    public function hasExampleSecret(): bool
    {
        return in_array(trim($this->swipeCardSecret), self::EXAMPLE_SECRETS, true);
    }

    private function getKey($length)
    {
        $key = $this->swipeCardSecret;
        if (strlen($key) >= $length) {
            return substr($key, 0, $length);
        }

        return str_pad('', $length, $key);

    }

    // Chiffre_de_Vigenère
    public function vigenereEncode($string)
    {
        $return = str_pad('', strlen($string), ' ', STR_PAD_LEFT);
        $key = $this->getKey(strlen($string));
        for ($pos = 0; $pos < strlen($string); ++$pos) {
            $return[$pos] = chr((ord($string[$pos]) + ord($key[$pos])) % 256);
        }

        return base64_encode($return);
    }

    public function vigenereDecode($string)
    {
        $string = base64_decode($string);
        $return = str_pad('', strlen($string), ' ', STR_PAD_LEFT);
        $key = $this->getKey(strlen($string));
        for ($pos = 0; $pos < strlen($string); ++$pos) {
            $return[$pos] = chr((ord($string[$pos]) - ord($key[$pos])) % 256);
        }

        return $return;
    }

    public static function generateCode()
    {
        $code = rand(0, pow(10, self::PADLENGTH));

        return str_pad($code, self::PADLENGTH, '0', STR_PAD_LEFT);
    }
}
