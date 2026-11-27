<?php

declare(strict_types=1);

namespace SchoolOs\ModuleTestkit;

use SchoolOs\ModuleApi\School\Institution;

/** A made-up institution; its other apps' addresses by their keys (`student_portal` => `https://diak.minta.example`). */
final class FakeInstitution implements Institution
{
    /**
     * @param array<string,string> $appUrls
     */
    public function __construct(private readonly string $name = 'Minta Iskola', private readonly string $shortName = 'Minta',
        private readonly string $timeZone = 'Europe/Budapest', private readonly string $baseUrl = 'https://minta.example',
        private readonly array $appUrls = ['student_portal' => 'https://diak.minta.example'],
        private readonly string $website = 'https://www.minta.example', private readonly string $officeEmail = 'titkarsag@minta.example')
    {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function shortName(): string
    {
        return $this->shortName;
    }

    public function website(): string
    {
        return $this->website;
    }

    public function timeZone(): \DateTimeZone
    {
        return new \DateTimeZone($this->timeZone);
    }

    public function url(string $path): string
    {
        return $this->baseUrl === '' ? '' : $this->baseUrl.'/'.ltrim($path, '/');
    }

    public function appUrl(string $app, string $path = ''): string
    {
        $base = $this->appUrls[$app] ?? '';
        return $base === '' || $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }

    public function logoUrl(): string
    {
        return '/assets/img/school-logo.png';
    }

    public function tabIconUrl(): string
    {
        return '/favicon.ico';
    }

    public function officeEmail(): string
    {
        return $this->officeEmail;
    }
}
