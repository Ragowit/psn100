<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use InvalidArgumentException;
use PSN100\CheatDetection\CheatRule;
use PSN100\CheatDetection\CheatRuleMode;
use PSN100\CheatDetection\CheatRuleTrophy;
use PSN100\CheatDetection\CheatRuleTrophyRepository;
use PSN100\CheatDetection\CheatRuleType;

/**
 * Turns the add and edit forms on admin/cheat-rules.php into a CheatRule.
 * Admins pick trophies by trophy id; the rule stores the game and order ids.
 */
final readonly class CheatRuleFormParser
{
    private const int MAX_LABEL_LENGTH = 255;
    // Column ranges in cheat_rule: min_seconds/max_seconds INT, min_count SMALLINT UNSIGNED.
    private const int MIN_SECONDS = -2147483648;
    private const int MAX_SECONDS = 2147483647;
    private const int MAX_COUNT = 65535;

    public function __construct(
        private CheatRuleTrophyRepository $trophyRepository,
    ) {
    }

    /**
     * Parses a new rule, or a changed definition of $existing (which keeps its
     * id, mode and on/off state).
     *
     * @throws InvalidArgumentException with a message that can be shown to the admin.
     */
    #[\NoDiscard]
    public function parse(AdminRequest $request, ?CheatRule $existing = null): CheatRule
    {
        $type = CheatRuleType::tryFrom($request->getPostString('rule_type'))
            ?? throw new InvalidArgumentException('Choose a rule type.');
        $mode = $existing?->mode
            ?? CheatRuleMode::tryFrom($request->getPostString('mode'))
            ?? throw new InvalidArgumentException('Choose a mode.');

        $isPair = $type === CheatRuleType::PAIR_TIMING;
        $isUnobtainable = $type === CheatRuleType::UNOBTAINABLE;

        $trophy = $this->requireTrophy($request, 'trophy_id', 'Trophy ID');
        $secondTrophy = $isPair ? $this->optionalTrophy($request, 'second_trophy_id', 'Second trophy ID') : null;
        if ($secondTrophy !== null && $secondTrophy->npCommunicationId !== $trophy->npCommunicationId) {
            throw new InvalidArgumentException(sprintf(
                'Both trophies must be in the same game (trophy %d is in %s, trophy %d is in %s).',
                $trophy->id,
                $trophy->gameName,
                $secondTrophy->id,
                $secondTrophy->gameName
            ));
        }

        $label = $request->getPostString('label');
        if ($label === '') {
            $label = $trophy->gameName;
        }
        if ($label === '' || mb_strlen($label) > self::MAX_LABEL_LENGTH) {
            throw new InvalidArgumentException('Label can be at most 255 characters.');
        }

        return new CheatRule(
            id: $existing?->id ?? 0,
            type: $type,
            mode: $mode,
            isActive: $existing?->isActive ?? true,
            npCommunicationId: $trophy->npCommunicationId,
            label: $label,
            orderId: $trophy->orderId,
            secondOrderId: $secondTrophy?->orderId,
            earnedFrom: $isUnobtainable ? $this->optionalDate($request, 'earned_from', 'Earned from') : null,
            earnedBefore: $isUnobtainable ? $this->optionalDate($request, 'earned_before', 'Earned before') : null,
            absoluteDifference: $isPair && $request->getPostString('absolute_difference') === '1',
            minSeconds: $isPair
                ? $this->optionalInt($request, 'min_seconds', 'Min seconds', self::MIN_SECONDS, self::MAX_SECONDS)
                : null,
            maxSeconds: $isPair
                ? $this->optionalInt($request, 'max_seconds', 'Max seconds', self::MIN_SECONDS, self::MAX_SECONDS)
                : null,
            minCount: $type === CheatRuleType::AFTER_MARKER
                ? $this->optionalInt($request, 'min_count', 'Min count', 1, self::MAX_COUNT)
                : null,
            note: $request->getPostString('note'),
        );
    }

    private function requireTrophy(AdminRequest $request, string $key, string $name): CheatRuleTrophy
    {
        return $this->optionalTrophy($request, $key, $name)
            ?? throw new InvalidArgumentException($name . ' is required.');
    }

    private function optionalTrophy(AdminRequest $request, string $key, string $name): ?CheatRuleTrophy
    {
        if ($request->getPostString($key) === '') {
            return null;
        }

        $id = $request->getPostPositiveInt($key)
            ?? throw new InvalidArgumentException($name . ' must be a positive whole number.');

        return $this->trophyRepository->findById($id)
            ?? throw new InvalidArgumentException('No trophy with ID ' . $id . ' exists.');
    }

    private function optionalInt(AdminRequest $request, string $key, string $name, int $min, int $max): ?int
    {
        if ($request->getPostString($key) === '') {
            return null;
        }

        $value = $request->getPostInt($key);
        if ($value === null || $value < $min || $value > $max) {
            throw new InvalidArgumentException(sprintf('%s must be a whole number from %d to %d.', $name, $min, $max));
        }

        return $value;
    }

    private function optionalDate(AdminRequest $request, string $key, string $name): ?DateTimeImmutable
    {
        $value = $request->getPostString($key);
        if ($value === '') {
            return null;
        }

        foreach (['!Y-m-d H:i:s', '!Y-m-d\TH:i:s', '!Y-m-d\TH:i', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false && DateTimeImmutable::getLastErrors() === false) {
                return $date;
            }
        }

        throw new InvalidArgumentException($name . ' must be a date (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS).');
    }
}
