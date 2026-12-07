<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Twig\Runtime;

use App\Configuration\SystemConfiguration;
use App\Constants;
use App\Entity\User;
use App\Event\PageActionsEvent;
use App\Event\ThemeEvent;
use App\Event\ThemeJavascriptTranslationsEvent;
use App\Utils\Color;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Extension\RuntimeExtensionInterface;

final class ThemeExtension implements RuntimeExtensionInterface
{
    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly TranslatorInterface $translator,
        private readonly SystemConfiguration $configuration,
        private readonly Security $security
    )
    {
    }

    /**
     * TODO 3.0 return string, remove Environment
     * @param array<string, mixed> $payload
     */
    public function trigger(Environment $environment, string $eventName, array $payload = []): ThemeEvent
    {
        /** @var User $user */
        $user = $this->security->getUser();
        $themeEvent = new ThemeEvent($user, $payload);
        $this->eventDispatcher->dispatch($themeEvent, $eventName);

        return $themeEvent;
    }

    /**
     * @param class-string $eventName
     */
    public function themeEvent(string $eventName): string
    {
        if (!class_exists($eventName)) {
            throw new \Exception('Unknown Theme Event triggered');
        }

        $themeEvent = new $eventName();
        if (!$themeEvent instanceof \Stringable) {
            throw new \Exception('Theme Event needs to be Stringable');
        }

        $this->eventDispatcher->dispatch($themeEvent);

        return (string) $themeEvent;
    }

    public function actions(User $user, string $action, string $view, array $payload = []): ThemeEvent
    {
        $themeEvent = new PageActionsEvent($user, $payload, $action, $view);
        $this->eventDispatcher->dispatch($themeEvent, $themeEvent->getEventName());

        return $themeEvent;
    }

    public function getJavascriptTranslations(): array
    {
        $event = new ThemeJavascriptTranslationsEvent(); // @phpstan-ignore new.deprecatedClass

        $this->eventDispatcher->dispatch($event);

        $all = [];
        foreach ($event->getTranslations() as $key => $translation) { // @phpstan-ignore method.deprecatedClass
            $all[$key] = $this->translator->trans($translation[0], [], $translation[1]);
        }

        return $all;
    }

    public function getProgressbarClass(float $percent, ?bool $reverseColors = false): string
    {
        $colors = ['xl' => 'bg-red', 'l' => 'bg-warning', 'm' => 'bg-green', 's' => 'bg-green', 'e' => ''];
        if (true === $reverseColors) {
            $colors = ['s' => 'bg-red', 'm' => 'bg-warning', 'l' => 'bg-green', 'xl' => 'bg-green', 'e' => ''];
        }

        if ($percent > 90) {
            $class = $colors['xl'];
        } elseif ($percent > 70) {
            $class = $colors['l'];
        } elseif ($percent > 50) {
            $class = $colors['m'];
        } elseif ($percent > 30) {
            $class = $colors['s'];
        } else {
            $class = $colors['e'];
        }

        return $class;
    }

    public function generateTitle(): string
    {
        return Constants::SOFTWARE;
    }

    public function colorize(?string $color, ?string $identifier = null): string
    {
        if ($color !== null) {
            return $color;
        }

        return (new Color())->getRandom($identifier);
    }

    /**
     * @return array<\DateTimeImmutable>
     */
    public function getTimePresets(string $timezone, bool $useCalendarTimeframe = false): array
    {
        $intervalMinutes = $this->configuration->getTimesheetIncrementMinutes();

        if ($intervalMinutes < 5) {
            return [];
        }

        $maxGridMinutes = 24 * 60 - $intervalMinutes;
        $minSeconds = 0;
        $maxSeconds = $maxGridMinutes * 60;

        if ($useCalendarTimeframe) {
            $minSeconds = $this->parseTimeToSeconds($this->configuration->getCalendarTimeframeBegin(), 0);
            $maxSeconds = min($maxGridMinutes * 60, $this->parseTimeToSeconds($this->configuration->getCalendarTimeframeEnd(), 24 * 3600 - 1));
        }

        // Fixed non-DST date so wall-clock preset labels do not shift on DST spring-forward days
        $baseDate = new \DateTimeImmutable('2020-01-15 00:00:00', new \DateTimeZone($timezone));
        $presets = [];

        for ($minutes = 0; $minutes <= $maxGridMinutes; $minutes += $intervalMinutes) {
            $seconds = $minutes * 60;
            if ($seconds >= $minSeconds && $seconds <= $maxSeconds) {
                $presets[] = $baseDate->setTime(intdiv($minutes, 60), $minutes % 60, 0);
            }
        }

        return $presets;
    }

    private function parseTimeToSeconds(string $time, int $defaultSeconds): int
    {
        if (preg_match('/^(?:([01]?[0-9]|2[0-3]):([0-5][0-9])(?::([0-5][0-9]))?|(24:00(?::00)?))$/', $time, $matches) !== 1) {
            return $defaultSeconds;
        }

        if (isset($matches[4])) {
            return 24 * 3600;
        }

        $seconds = isset($matches[3]) ? (int) $matches[3] : 0;

        return ((int) $matches[1]) * 3600 + ((int) $matches[2]) * 60 + $seconds;
    }
}
