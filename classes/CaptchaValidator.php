<?php

namespace Plain\Formblock;

use Kirby\Toolkit\Str;
use Kirby\Http\Remote;

/**
 * @package   Kirby Form Block Suite
 * @author    Roman Gsponer <support@plain-solutions.net>
 * @link      https://github.com/plain-solutions-gmbh/
 * @copyright Roman Gsponer
 * @license   MIT / 
 */

class CaptchaValidator
{
    /**
     * Captcha configuration
     * @var array
     */
    private $config;

    /**
     * Field instance
     * @var Field
     */
    private $field;

    /**
     * API responses of the current request. A token is only valid once,
     * but the same form block can be built several times per request.
     * @var array
     */
    private static $responses = [];

    public function __construct(Field $field)
    {
        $this->field = $field;
        $this->config = option('plain.formblock.captcha', []);
    }

    /**
     * Get configured captcha mode
     * @return string
     */
    private function mode(): string
    {
        return $this->config['mode'] ?? 'math';
    }

    /**
     * Check if the captcha is verified by a service with a single use token
     * @return bool
     */
    public function usesToken(): bool
    {
        return in_array($this->mode(), ['hcaptcha', 'recaptcha_v2', 'recaptcha_v3'], true);
    }

    /**
     * Validate captcha based on mode
     * @return string Error message key (empty if valid)
     */
    public function validate(): string
    {
        // Live validation must not use up the token, the submit needs it
        if ($this->usesToken() && get('field_validation') !== null) {
            return '';
        }

        return match ($this->mode()) {
            'math' => $this->validateMath(),
            'hcaptcha' => $this->validateHCaptcha(),
            'recaptcha_v2' => $this->validateRecaptchaV2(),
            'recaptcha_v3' => $this->validateRecaptchaV3(),
            default => 'captcha_fatal_secret',
        };
    }

    /**
     * Validate math captcha
     * @return string
     */
    private function validateMath(): string
    {
        $captchaId = get('captcha-id');
        
        if (!$captchaId) {
            return 'captcha_fail';
        }

        $calc = array_sum(explode('_', $captchaId));
        $userAnswer = $this->field->value();

        if (strval($calc) !== $userAnswer) {
            return 'captcha_fail';
        }

        return '';
    }

    /**
     * Validate hCaptcha
     * @return string
     */
    private function validateHCaptcha(): string
    {
        $token = $this->token('h-captcha-response');

        if (!$token) {
            return 'captcha_fail';
        }

        $secret = $this->config['hcaptcha']['secret'] ?? null;

        if (!$secret) {
            return 'captcha_fatal_secret';
        }

        $data = $this->siteverify('https://api.hcaptcha.com/siteverify', $secret, $token);

        if ($data === null) {
            return 'captcha_fatal_api';
        }

        return ($data['success'] ?? false) ? '' : 'captcha_fail';
    }

    /**
     * Validate reCAPTCHA v2
     * @return string
     */
    private function validateRecaptchaV2(): string
    {
        $token = $this->token('g-recaptcha-response');

        if (!$token) {
            return 'captcha_fail';
        }

        return $this->verifyRecaptcha($token, null);
    }

    /**
     * Validate reCAPTCHA v3
     * @return string
     */
    private function validateRecaptchaV3(): string
    {
        $token = $this->token('g-recaptcha-response');

        if (!$token) {
            return 'captcha_fail';
        }

        $threshold = $this->config['recaptcha']['v3']['threshold'] ?? 0.5;

        return $this->verifyRecaptcha($token, $threshold);
    }

    /**
     * Verify reCAPTCHA token
     * @param string $token
     * @param float|null $threshold v3 threshold
     * @return string
     */
    private function verifyRecaptcha(string $token, ?float $threshold = null): string
    {
        $secret = $this->config['recaptcha']['secret'] ?? null;

        if (!$secret) {
            return 'captcha_fatal_secret';
        }

        $data = $this->siteverify('https://www.google.com/recaptcha/api/siteverify', $secret, $token);

        if ($data === null) {
            return 'captcha_fatal_api';
        }

        if (!($data['success'] ?? false)) {
            return 'captcha_fail';
        }

        if ($threshold !== null && isset($data['score'])) {
            if ($data['score'] < $threshold) {
                return 'captcha_fatal_score';
            }
        }

        return '';
    }

    /**
     * Get the captcha token from the request
     * @param string $name
     * @return string|null
     */
    private function token(string $name): ?string
    {
        $token = get($name);

        return (is_string($token) && $token !== '') ? $token : null;
    }

    /**
     * Send the token to the captcha service, only once per request
     * @param string $url
     * @param string $secret
     * @param string $token
     * @return array|null API response, null if the service is not available
     */
    private function siteverify(string $url, string $secret, string $token): ?array
    {
        $key = implode("\n", [$url, $secret, $token]);

        if (!array_key_exists($key, self::$responses)) {
            try {
                $data = Remote::post($url, [
                    'data' => [
                        'secret' => $secret,
                        'response' => $token,
                    ]
                ])->json();
            } catch (\Throwable $e) {
                $data = null;
            }

            self::$responses[$key] = is_array($data) ? $data : null;
        }

        return self::$responses[$key];
    }
}
