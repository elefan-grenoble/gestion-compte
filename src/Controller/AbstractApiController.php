<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\ParameterBag;

/**
 * What the controllers of the JSON API (/api/v1) have in common: the format
 * of the errors and of the paginated lists, and the reading of the query
 * parameters (ISO 8601 dates, positive integers, page and limit).
 *
 * Errors are {"error": {"code": "...", "message": "..."}}; lists are
 * {"items": [...], "page": 1, "limit": 100, "total": 123}.
 */
abstract class AbstractApiController extends AbstractController
{
    protected const DEFAULT_LIMIT = 100;
    protected const MAX_LIMIT = 500;
    private const DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d{1,9})?)?(Z|[+-]\d{2}:\d{2})?)?$/';

    /**
     * An error answer.
     *
     * @param int    $status  the HTTP status
     * @param string $code    a stable identifier the caller can test (invalid_parameter, shift_not_found...)
     * @param string $message an explanation for the developer of the calling tool
     */
    protected function error(int $status, string $code, string $message): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message]], $status);
    }

    /**
     * One page of a list.
     *
     * @param array<int, mixed> $items the page's items
     * @param int               $total the number of items of the whole selection
     */
    protected function paginated(array $items, int $page, int $limit, int $total): JsonResponse
    {
        return new JsonResponse([
            'items' => $items,
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
        ]);
    }

    /**
     * The "page" and "limit" parameters.
     *
     * @return null|array{int, int} [page, limit]; null when one is not a positive integer, the limit is above MAX_LIMIT or the offset of the page does not fit in an integer
     */
    protected function readPage(ParameterBag $query): ?array
    {
        $page = $this->positiveInt($query->get('page'), 1);
        $limit = $this->positiveInt($query->get('limit'), self::DEFAULT_LIMIT);
        if (false === $page || false === $limit || $limit > self::MAX_LIMIT || $page - 1 > intdiv(PHP_INT_MAX, $limit)) {
            return null;
        }

        return [$page, $limit];
    }

    /**
     * An ISO 8601 date or date-time, in the timezone of the application when
     * none is given. A date alone is midnight; as an upper bound ($endOfDay)
     * it is the midnight that ends that day.
     *
     * @param mixed $value
     */
    protected function parseDate($value, bool $endOfDay): ?\DateTimeImmutable
    {
        if (!is_string($value) || !preg_match(self::DATE_PATTERN, $value)) {
            return null;
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            return null;
        }
        // 2031-02-30 is not an error for PHP, which moves it to March
        $errors = \DateTimeImmutable::getLastErrors();
        if ($errors && ($errors['warning_count'] || $errors['error_count'])) {
            return null;
        }
        if (false === strpos($value, 'T') && $endOfDay) {
            $date = $date->modify('+1 day');
        }

        return $date->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    /**
     * A query parameter that must be a positive integer (an id, a page number...).
     *
     * @param mixed    $value
     * @param null|int $default returned when the parameter is absent
     *
     * @return null|false|int false when the value is not a positive integer: an empty value is one, only the absence of the parameter gives the default
     */
    protected function positiveInt($value, ?int $default)
    {
        if (null === $value) {
            return $default;
        }
        if (!is_string($value) || !ctype_digit($value) || (int) $value < 1) {
            return false;
        }

        return (int) $value;
    }
}
