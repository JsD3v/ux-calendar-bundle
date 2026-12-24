<?php

namespace JeanSebastienChristophe\CalendarBundle\ICal;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;

/**
 * An event read from an external calendar. Never persisted, never editable.
 *
 * It implements CalendarEventInterface so the grids can place it like any
 * other event, but it has no database id: use {@see getExternalReference()}
 * to tell it apart and to identify it.
 */
final class ExternalEvent implements CalendarEventInterface
{
    public function __construct(
        private readonly string $source,
        private readonly string $uid,
        private readonly string $title,
        private readonly \DateTimeInterface $startDate,
        private readonly \DateTimeInterface $endDate,
        private readonly bool $allDay = false,
        private readonly ?string $description = null,
        private readonly ?string $color = null,
    ) {
    }

    /**
     * Identifies one occurrence: a recurring event shares its UID between all
     * of them, so the start date is part of the reference.
     */
    public function getExternalReference(): string
    {
        return $this->source . ':' . substr(hash('sha256', $this->uid . '|' . $this->startDate->getTimestamp()), 0, 16);
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getId(): ?int
    {
        return null;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getStartDate(): \DateTimeInterface
    {
        return $this->startDate;
    }

    public function getEndDate(): \DateTimeInterface
    {
        return $this->endDate;
    }

    public function isAllDay(): bool
    {
        return $this->allDay;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function getCreatedAt(): \DateTimeInterface
    {
        return $this->startDate;
    }

    public function getUpdatedAt(): \DateTimeInterface
    {
        return $this->startDate;
    }

    /**
     * @return string[]
     */
    public function getExcludedDates(): array
    {
        return [];
    }

    public function isExcludedDate(\DateTimeInterface $date): bool
    {
        return false;
    }

    public function setTitle(string $title): static
    {
        throw $this->readOnly();
    }

    public function setStartDate(\DateTimeInterface $startDate): static
    {
        throw $this->readOnly();
    }

    public function setEndDate(\DateTimeInterface $endDate): static
    {
        throw $this->readOnly();
    }

    public function setAllDay(bool $allDay): static
    {
        throw $this->readOnly();
    }

    public function setDescription(?string $description): static
    {
        throw $this->readOnly();
    }

    public function setColor(?string $color): static
    {
        throw $this->readOnly();
    }

    /**
     * @param string[]|null $excludedDates
     */
    public function setExcludedDates(?array $excludedDates): static
    {
        throw $this->readOnly();
    }

    public function excludeDate(\DateTimeInterface $date): static
    {
        throw $this->readOnly();
    }

    public function includeDate(\DateTimeInterface $date): static
    {
        throw $this->readOnly();
    }

    private function readOnly(): \LogicException
    {
        return new \LogicException(sprintf('Events from the external calendar "%s" are read-only.', $this->source));
    }
}
