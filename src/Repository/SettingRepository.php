<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Setting;
use Doctrine\ORM\EntityRepository;

/**
 * @extends EntityRepository<Setting>
 */
class SettingRepository extends EntityRepository
{
    /**
     * @return array<string, mixed> values decoded from JSON
     */
    public function findAllAsKeyValue(): array
    {
        $rows = $this->createQueryBuilder('setting')
            ->getQuery()
            ->getArrayResult()
        ;

        $result = [];
        foreach ($rows as $row) {
            $result[$row['key']] = null === $row['value'] ? null : json_decode($row['value'], true);
        }

        return $result;
    }
}
