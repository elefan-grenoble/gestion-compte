<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Setting;
use App\Repository\SettingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;

final class SettingsManager
{
    private SettingRepository $repo;
    private CacheInterface $cache;
    private EntityManagerInterface $em;

    public function __construct(
        CacheInterface $cache,
        EntityManagerInterface $em
    ) {
        $this->em = $em;
        $this->cache = $cache;
        $this->repo = $em->getRepository(Setting::class);
    }

    /**
     * @param mixed $default used when the setting is neither saved nor in Setting::DEFAULTS
     *
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        return $this->all()[$key] ?? $default ?? Setting::DEFAULTS[$key] ?? null;
    }

    public function set(string $key, string $value): void
    {
        $setting = $this->repo->findOneBy(['key' => $key]) ?? new Setting($key, $value);
        $setting->setValue($value);
        $this->em->persist($setting);
        $this->em->flush();
        $this->cache->delete('settings.all');
    }

    /**
     * @param array<string, mixed> $settings
     */
    public function setAll(array $settings): void
    {
        foreach ($settings as $key => $value) {
            $this->set($key, json_encode($value));
        }
    }

    /**
     * Settings saved in the database only.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->cache->get('settings.all', fn() => $this->repo->findAllAsKeyValue());
    }

    /**
     * Value used by the application for every setting: the saved one, else the default.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $saved = array_filter($this->all(), fn($value) => null !== $value);

        return array_merge(Setting::DEFAULTS, $saved);
    }
}
