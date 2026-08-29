<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Admin\Field;

use JeanSebastienChristophe\CalendarBundle\Admin\Field\CalendarField;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;

/**
 * The field's defaults and its option names are a public contract: an
 * application configures the widget through them, and the Twig template reads
 * them back by name. Changing one silently is a BC break, hence the assertions
 * on the literal values.
 */
class CalendarFieldTest extends TestCase
{
    public function testItIsBoundToItsPropertyAndTemplate(): void
    {
        $dto = CalendarField::new('startDate')->getAsDto();

        $this->assertSame('startDate', $dto->getProperty());
        $this->assertSame('@Calendar/admin/field/calendar.html.twig', $dto->getTemplatePath());
        $this->assertSame(HiddenType::class, $dto->getFormType());
        $this->assertStringContainsString('field-calendar', $dto->getCssClass());
    }

    public function testItFallsBackToADefaultLabel(): void
    {
        $this->assertSame('Calendrier', CalendarField::new('startDate')->getAsDto()->getLabel());
    }

    public function testAnExplicitLabelWins(): void
    {
        $this->assertSame('Agenda', CalendarField::new('startDate', 'Agenda')->getAsDto()->getLabel());
    }

    /**
     * A label of `false` hides it in EasyAdmin; the `?:` fallback must not
     * turn that into the default label.
     */
    public function testAFalseLabelIsPreserved(): void
    {
        $this->assertFalse(CalendarField::new('startDate', false)->getAsDto()->getLabel());
    }

    public function testTheDocumentedDefaultsAreSet(): void
    {
        $dto = CalendarField::new('startDate')->getAsDto();

        $this->assertTrue($dto->getCustomOption(CalendarField::OPTION_SHOW_NAVIGATION));
        $this->assertTrue($dto->getCustomOption(CalendarField::OPTION_SHOW_TODAY_BUTTON));
        $this->assertSame('month', $dto->getCustomOption(CalendarField::OPTION_DEFAULT_VIEW));
        $this->assertSame(3, $dto->getCustomOption(CalendarField::OPTION_MAX_EVENTS_PER_DAY));
        $this->assertTrue($dto->getCustomOption(CalendarField::OPTION_CLICKABLE_EVENTS));
        $this->assertSame('500px', $dto->getCustomOption(CalendarField::OPTION_CALENDAR_HEIGHT));
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function setterProvider(): array
    {
        return [
            'showNavigation'      => ['showNavigation', false, CalendarField::OPTION_SHOW_NAVIGATION],
            'showTodayButton'     => ['showTodayButton', false, CalendarField::OPTION_SHOW_TODAY_BUTTON],
            'setDefaultView'      => ['setDefaultView', 'week', CalendarField::OPTION_DEFAULT_VIEW],
            'setMaxEventsPerDay'  => ['setMaxEventsPerDay', 10, CalendarField::OPTION_MAX_EVENTS_PER_DAY],
            'setClickableEvents'  => ['setClickableEvents', false, CalendarField::OPTION_CLICKABLE_EVENTS],
            'setCalendarHeight'   => ['setCalendarHeight', '800px', CalendarField::OPTION_CALENDAR_HEIGHT],
        ];
    }

    /**
     * @dataProvider setterProvider
     */
    public function testEachSetterOverridesItsOption(string $method, mixed $value, string $option): void
    {
        $field = CalendarField::new('startDate')->{$method}($value);

        $this->assertSame($value, $field->getAsDto()->getCustomOption($option));
    }

    /**
     * @dataProvider setterProvider
     */
    public function testEachSetterIsChainable(string $method, mixed $value): void
    {
        $field = CalendarField::new('startDate');

        $this->assertSame($field, $field->{$method}($value));
    }

    public function testTheSettersCompose(): void
    {
        $dto = CalendarField::new('startDate')
            ->showNavigation(false)
            ->setDefaultView('day')
            ->setMaxEventsPerDay(1)
            ->setCalendarHeight('300px')
            ->getAsDto();

        $this->assertFalse($dto->getCustomOption(CalendarField::OPTION_SHOW_NAVIGATION));
        $this->assertSame('day', $dto->getCustomOption(CalendarField::OPTION_DEFAULT_VIEW));
        $this->assertSame(1, $dto->getCustomOption(CalendarField::OPTION_MAX_EVENTS_PER_DAY));
        $this->assertSame('300px', $dto->getCustomOption(CalendarField::OPTION_CALENDAR_HEIGHT));
        $this->assertTrue(
            $dto->getCustomOption(CalendarField::OPTION_SHOW_TODAY_BUTTON),
            'an untouched option keeps its default'
        );
    }

    public function testTwoFieldsDoNotShareState(): void
    {
        $a = CalendarField::new('startDate')->setDefaultView('week');
        $b = CalendarField::new('endDate');

        $this->assertSame('week', $a->getAsDto()->getCustomOption(CalendarField::OPTION_DEFAULT_VIEW));
        $this->assertSame('month', $b->getAsDto()->getCustomOption(CalendarField::OPTION_DEFAULT_VIEW));
    }
}
