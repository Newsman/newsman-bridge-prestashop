<?php

declare(strict_types=1);

namespace Newsman\Bridge\PrestaShop;

/**
 * Writes what the NewsMAN client logs to the PrestaShop logs (Advanced Parameters > Logs),
 * through PrestaShopLogger::addLog().
 *
 *     $provider = new ClientProvider($userIdKey, $apiKeyKey, 'my-module/1.2.0', new PrestaShopLogAdapter());
 *
 * The PrestaShop logs are a database table, and PrestaShop can email the shop owner from a
 * severity on: keep the default level unless you are looking for a problem. The client never
 * logs the API key or the parameters of a call.
 */
final class PrestaShopLogAdapter
{
    private const LEVELS = [
        'debug' => 0,
        'info' => 1,
        'notice' => 2,
        'warning' => 3,
        'error' => 4,
        'critical' => 5,
        'alert' => 6,
        'emergency' => 7,
    ];

    private int $minLevel;

    private string $objectType;

    /**
     * @param string $minLevel   The lowest level that is written: "warning" keeps failed calls only,
     *                           "debug" writes every call
     * @param string $objectType Shown in the "Object type" column of the logs; letters, digits and
     *                           underscores
     */
    public function __construct(string $minLevel = 'warning', string $objectType = 'NewsmanSdk')
    {
        if (!isset(self::LEVELS[$minLevel])) {
            throw new \InvalidArgumentException(sprintf('Unknown log level "%s".', $minLevel));
        }
        if (1 !== preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $objectType)) {
            throw new \InvalidArgumentException('The object type may have letters, digits and underscores only.');
        }

        $this->minLevel = self::LEVELS[$minLevel];
        $this->objectType = $objectType;
    }

    /**
     * @param mixed                $level
     * @param mixed                $message
     * @param array<string, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        $level = is_scalar($level) ? strtolower((string) $level) : '';
        $rank = self::LEVELS[$level] ?? self::LEVELS['error'];
        if ($rank < $this->minLevel) {
            return;
        }

        $message = is_scalar($message) || (is_object($message) && method_exists($message, '__toString')) ? (string) $message : '';
        $rest = [];
        foreach ($context as $key => $value) {
            $placeholder = '{' . $key . '}';
            if (false !== strpos($message, $placeholder) && (is_scalar($value) || null === $value)) {
                $message = str_replace($placeholder, (string) $value, $message);
            } elseif (is_scalar($value) || null === $value) {
                $rest[$key] = $value;
            }
        }
        if ([] !== $rest) {
            $message .= ' ' . json_encode($rest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }

        // PrestaShop severities: 1 informative, 2 warning, 3 error, 4 major issue.
        if ($rank >= self::LEVELS['critical']) {
            $severity = 4;
        } elseif ($rank >= self::LEVELS['error']) {
            $severity = 3;
        } elseif ($rank >= self::LEVELS['warning']) {
            $severity = 2;
        } else {
            $severity = 1;
        }

        // The last argument: the same failure twice is two entries, not one.
        \PrestaShopLogger::addLog($message, $severity, null, $this->objectType, null, true);
    }
}
