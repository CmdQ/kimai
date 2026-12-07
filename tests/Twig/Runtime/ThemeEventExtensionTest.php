<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Twig\Runtime;

use App\Entity\User;
use App\Event\ThemeEvent;
use App\Tests\Configuration\TestConfigLoader;
use App\Tests\Event\ThemeJavascriptTranslationsEventTest;
use App\Tests\Mocks\SystemConfigurationFactory;
use App\Twig\Runtime\ThemeExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\AppVariable;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[CoversClass(ThemeExtension::class)]
class ThemeEventExtensionTest extends TestCase
{
    private function getDefaultSettings(): array
    {
        return [
            'theme' => [
                'show_about' => true,
                'chart' => [
                    'background_color' => 'rgba(0,115,183,0.7)',
                    'border_color' => '#3b8bba',
                    'grid_color' => 'rgba(0,0,0,.05)',
                    'height' => '200'
                ],
                'branding' => [
                    'logo' => null,
                    'company' => null,
                ],
            ],
        ];
    }

    protected function getSut(bool $hasListener = true, array $settings = []): ThemeExtension
    {
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->expects($hasListener ? $this->once() : $this->never())->method('dispatch');

        $translator = $this->getMockBuilder(TranslatorInterface::class)->getMock();
        $translator->method('trans')->willReturn('foo');

        $security = $this->getMockBuilder(Security::class)->disableOriginalConstructor()->getMock();
        $security->method('getUser')->willReturn(null);

        $configs = [];
        $loader = new TestConfigLoader($configs);
        $configuration = SystemConfigurationFactory::create($loader, array_replace_recursive($this->getDefaultSettings(), $settings));

        return new ThemeExtension($dispatcher, $translator, $configuration, $security);
    }

    protected function getEnvironment(): Environment
    {
        $mock = $this->getMockBuilder(UsernamePasswordToken::class)->onlyMethods(['getUser'])->disableOriginalConstructor()->getMock();
        $mock->method('getUser')->willReturn(new User());
        /** @var UsernamePasswordToken&MockObject $token */
        $token = $mock;

        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken($token);

        $app = new AppVariable();
        $app->setTokenStorage($tokenStorage);

        $environment = new Environment(new FilesystemLoader());
        $environment->addGlobal('app', $app);

        return $environment;
    }

    public function testTrigger(): void
    {
        $sut = $this->getSut();
        $event = $sut->trigger($this->getEnvironment(), 'foo', []);
        self::assertInstanceOf(ThemeEvent::class, $event);
    }

    public function testJavascriptTranslations(): void
    {
        $sut = $this->getSut();
        $values = $sut->getJavascriptTranslations();
        self::assertCount(ThemeJavascriptTranslationsEventTest::COUNTER, $values);
    }

    public static function getProgressbarColors()
    {
        yield ['bg-red', 100, false];
        yield ['bg-red', 91, false];
        yield ['bg-warning', 90, false];
        yield ['bg-warning', 80, false];
        yield ['bg-warning', 71, false];
        yield ['bg-green', 70, false];
        yield ['bg-green', 60, false];
        yield ['bg-green', 51, false];
        yield ['bg-green', 50, false];
        yield ['bg-green', 40, false];
        yield ['bg-green', 31, false];
        yield ['', 30, false];
        yield ['', 20, false];
        yield ['', 10, false];
        yield ['', 0, false];
        yield ['bg-green', 100, true];
        yield ['bg-green', 91, true];
        yield ['bg-green', 90, true];
        yield ['bg-green', 80, true];
        yield ['bg-green', 71, true];
        yield ['bg-warning', 70, true];
        yield ['bg-warning', 60, true];
        yield ['bg-warning', 51, true];
        yield ['bg-red', 50, true];
        yield ['bg-red', 40, true];
        yield ['bg-red', 31, true];
        yield ['', 30, true];
        yield ['', 20, true];
        yield ['', 10, true];
        yield ['', 0, true];
    }

    #[DataProvider('getProgressbarColors')]
    public function testProgressbarClass(string $expected, int $percent, ?bool $reverseColors = false): void
    {
        $sut = $this->getSut(false);
        self::assertEquals($expected, $sut->getProgressbarClass($percent, $reverseColors));
    }

    public function testGetTitle(): void
    {
        $sut = $this->getSut(false);
        self::assertEquals('Kimai', $sut->generateTitle());
    }

    public function testGetTimePresetsDefaultAndFullDayEquivalence(): void
    {
        $sut = $this->getSut(false, [
            'timesheet' => [
                'time_increment' => 15,
            ],
            'calendar' => [
                'visibleHours' => [
                    'begin' => '00:00',
                    'end' => '23:59',
                ],
            ],
        ]);

        $allDay = array_map(static fn (\DateTimeImmutable $dt): string => $dt->format('H:i'), $sut->getTimePresets('UTC'));
        $calendarFullDay = array_map(static fn (\DateTimeImmutable $dt): string => $dt->format('H:i'), $sut->getTimePresets('UTC', true));

        self::assertCount(96, $allDay);
        self::assertSame('00:00', $allDay[0]);
        self::assertSame('23:45', $allDay[95]);
        self::assertSame($allDay, $calendarFullDay);

        $sutWith24 = $this->getSut(false, [
            'timesheet' => [
                'time_increment' => 15,
            ],
            'calendar' => [
                'visibleHours' => [
                    'begin' => '00:00',
                    'end' => '24:00',
                ],
            ],
        ]);
        $calendarFullDay24 = array_map(static fn (\DateTimeImmutable $dt): string => $dt->format('H:i'), $sutWith24->getTimePresets('UTC', true));
        self::assertSame($allDay, $calendarFullDay24);
    }

    public function testGetTimePresetsWithCalendarTimeframe(): void
    {
        $sut = $this->getSut(false, [
            'timesheet' => [
                'time_increment' => 15,
            ],
            'calendar' => [
                'visibleHours' => [
                    'begin' => '07:00',
                    'end' => '20:00',
                ],
            ],
        ]);

        // Without opt-in, all-day presets remain unchanged
        $unfiltered = $sut->getTimePresets('Europe/Berlin');
        self::assertCount(96, $unfiltered);
        self::assertSame('Europe/Berlin', $unfiltered[0]->getTimezone()->getName());

        // With opt-in, presets are filtered inclusively to 07:00..20:00
        $filtered = $sut->getTimePresets('Europe/Berlin', true);
        $formatted = array_map(static fn (\DateTimeImmutable $dt): string => $dt->format('H:i'), $filtered);
        self::assertCount(53, $formatted);
        self::assertSame('07:00', $formatted[0]);
        self::assertSame('20:00', $formatted[52]);
        self::assertSame('Europe/Berlin', $filtered[0]->getTimezone()->getName());
    }

    public function testGetTimePresetsWithNonAlignedAndEmptyCalendarTimeframe(): void
    {
        $sut = $this->getSut(false, [
            'timesheet' => [
                'time_increment' => 15,
            ],
            'calendar' => [
                'visibleHours' => [
                    'begin' => '07:07',
                    'end' => '20:00',
                ],
            ],
        ]);

        $formatted = array_map(static fn (\DateTimeImmutable $dt): string => $dt->format('H:i'), $sut->getTimePresets('UTC', true));
        self::assertSame('07:15', $formatted[0]);
        self::assertSame('20:00', $formatted[\count($formatted) - 1]);

        $sutEmpty = $this->getSut(false, [
            'timesheet' => [
                'time_increment' => 15,
            ],
            'calendar' => [
                'visibleHours' => [
                    'begin' => '07:01',
                    'end' => '07:14',
                ],
            ],
        ]);

        self::assertSame([], $sutEmpty->getTimePresets('UTC', true));
    }

    public function testGetTimePresetsWithSingleDigitHourAndSecondsBounds(): void
    {
        $sutSingleDigit = $this->getSut(false, [
            'timesheet' => [
                'time_increment' => 15,
            ],
            'calendar' => [
                'visibleHours' => [
                    'begin' => '7:00',
                    'end' => '20:00',
                ],
            ],
        ]);

        $singleDigit = array_map(static fn (\DateTimeImmutable $dt): string => $dt->format('H:i'), $sutSingleDigit->getTimePresets('UTC', true));
        self::assertCount(53, $singleDigit);
        self::assertSame('07:00', $singleDigit[0]);
        self::assertSame('20:00', $singleDigit[52]);

        $sutSeconds = $this->getSut(false, [
            'timesheet' => [
                'time_increment' => 15,
            ],
            'calendar' => [
                'visibleHours' => [
                    'begin' => '07:00:30',
                    'end' => '20:00:30',
                ],
            ],
        ]);

        $withSeconds = array_map(static fn (\DateTimeImmutable $dt): string => $dt->format('H:i'), $sutSeconds->getTimePresets('UTC', true));
        self::assertSame('07:15', $withSeconds[0]);
        self::assertSame('20:00', $withSeconds[\count($withSeconds) - 1]);
    }

    public function testGetTimePresetsAreDstSafeWallClockLabels(): void
    {
        $sut = $this->getSut(false, [
            'timesheet' => [
                'time_increment' => 15,
            ],
            'calendar' => [
                'visibleHours' => [
                    'begin' => '02:00',
                    'end' => '02:45',
                ],
            ],
        ]);

        $dstWindow = array_map(static fn (\DateTimeImmutable $dt): string => $dt->format('H:i'), $sut->getTimePresets('Europe/Berlin', true));
        self::assertSame(['02:00', '02:15', '02:30', '02:45'], $dstWindow);

        $allDay = array_map(static fn (\DateTimeImmutable $dt): string => $dt->format('H:i'), $sut->getTimePresets('Europe/Berlin'));
        self::assertCount(96, array_unique($allDay));
    }

    public function testGetTimePresetsDisabledWhenIncrementBelowFive(): void
    {
        $sut = $this->getSut(false, [
            'timesheet' => [
                'time_increment' => 1,
            ],
            'calendar' => [
                'visibleHours' => [
                    'begin' => '07:00',
                    'end' => '20:00',
                ],
            ],
        ]);

        self::assertSame([], $sut->getTimePresets('UTC', true));
    }
}
