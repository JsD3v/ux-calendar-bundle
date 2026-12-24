<?php

namespace JeanSebastienChristophe\CalendarBundle\Tests\Functional;

use JeanSebastienChristophe\CalendarBundle\Entity\Event;

/**
 * The Twig write path: the forms an end user actually posts.
 */
class CalendarWriteTest extends FunctionalTestCase
{
    public function testTheCreationFormRenders(): void
    {
        $client = $this->browser();

        $client->request('GET', '/events/new');

        $this->assertResponseIsSuccessful();
    }

    public function testAnEventCanBeCreatedThroughTheForm(): void
    {
        $client = $this->browser();
        $crawler = $client->request('GET', '/events/new');

        $form = $crawler->filter('form')->form();
        $client->submit($form, $this->formValues($form->getName(), [
            'title' => 'Créé par le formulaire',
            'startDate' => '2025-01-15T10:00',
            'endDate' => '2025-01-15T11:00',
        ]));

        $this->assertResponseRedirects();

        $events = $this->entityManager()->getRepository(Event::class)->findAll();
        $this->assertCount(1, $events);
        $this->assertSame('Créé par le formulaire', $events[0]->getTitle());
    }

    /**
     * Posting the form with its date left empty must come back as a validation
     * error, not as a 500.
     */
    public function testAnEmptyDateIsAValidationErrorNotACrash(): void
    {
        $client = $this->browser();
        $crawler = $client->request('GET', '/events/new');

        $form = $crawler->filter('form')->form();
        $client->submit($form, $this->formValues($form->getName(), [
            'title' => 'Sans date',
            'startDate' => '',
            'endDate' => '',
        ]));

        $this->assertLessThan(
            500,
            $client->getResponse()->getStatusCode(),
            'an empty date must not reach a non-nullable setter'
        );
        $this->assertCount(0, $this->entityManager()->getRepository(Event::class)->findAll());
    }

    /**
     * createFromFormat() turns February 31st into March 3rd without a word.
     */
    public function testAnImpossibleDateIsNotFound(): void
    {
        $client = $this->browser();

        foreach (['/events/week/2025-02-31', '/events/day/2025-13-45'] as $url) {
            $client->request('GET', $url);
            $this->assertResponseStatusCodeSame(404, $url);
        }
    }

    /**
     * @param array<string, string> $values
     * @return array<string, string>
     */
    private function formValues(string $name, array $values): array
    {
        $prefixed = [];

        foreach ($values as $field => $value) {
            $prefixed[$name . '[' . $field . ']'] = $value;
        }

        return $prefixed;
    }
}
