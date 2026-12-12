<?php
/**
 * Copyright © WillSco All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace WillSco\EasyShippingRulesM2\Model;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use WillSco\EasyShippingRulesM2\Model\ResourceModel\Rule\CollectionFactory as RuleCollectionFactory;

/**
 * Validates active rules against a quote address.
 *
 * Active rules are loaded once per request, and a rule that (directly or indirectly)
 * references itself through a "Shipping Rule" condition is treated as not valid
 * instead of recursing forever. The rule tester can also choose which rules count as active.
 * While rates are processed, each rule is evaluated at most once (see runMemoized()).
 */
class RuleValidator implements ResetAfterRequestInterface
{
    /**
     * @var array<int, Rule>|null
     */
    private ?array $activeRules = null;

    /**
     * @var array<int, true>
     */
    private array $validating = [];

    /**
     * Results of the current memoized run, by rule ID and validated object; null outside of one.
     *
     * @var array<string, bool>|null
     */
    private ?array $results = null;

    /**
     * How many times a cycle was cut, so results depending on a cut are not memoized.
     *
     * @var int
     */
    private int $cycleCuts = 0;

    /**
     * Rules treated as active instead of the enabled ones, while the rule tester runs.
     *
     * @var int[]|null
     */
    private ?array $simulatedRuleIds = null;

    /**
     * Day used instead of today while the rule tester runs (YYYY-MM-DD).
     *
     * @var string|null
     */
    private ?string $simulatedDate = null;

    /**
     * Initialize dependencies.
     *
     * @param RuleCollectionFactory $ruleCollectionFactory
     * @param TimezoneInterface $timezone
     */
    public function __construct(
        private readonly RuleCollectionFactory $ruleCollectionFactory,
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * Drop cached data between requests of a long-running application server.
     *
     * @return void
     */
    public function _resetState(): void
    {
        $this->activeRules = null;
        $this->results = null;
        $this->validating = [];
        $this->cycleCuts = 0;
        $this->simulatedRuleIds = null;
        $this->simulatedDate = null;
    }

    /**
     * Day the rule dates are checked against (YYYY-MM-DD): today in the current store, or the simulated day.
     *
     * @return string
     */
    public function getDate(): string
    {
        return $this->simulatedDate ?? $this->timezone->scopeDate()->format('Y-m-d');
    }

    /**
     * Run a callback as if today were the given day (YYYY-MM-DD), for the rule tester.
     *
     * @param string $date
     * @param callable $callback
     * @return mixed callback result
     */
    public function runAtDate(string $date, callable $callback)
    {
        $previous = $this->simulatedDate;
        $previousResults = $this->results;
        $this->simulatedDate = $date;
        $this->activeRules = null;
        $this->results = null;
        try {
            return $callback();
        } finally {
            $this->simulatedDate = $previous;
            $this->activeRules = null;
            $this->results = $previousResults;
        }
    }

    /**
     * Whether valid.
     *
     * @param int $ruleId
     * @param AbstractModel $address
     * @return bool|null null when the rule does not exist or is inactive
     */
    public function isValid(int $ruleId, AbstractModel $address): ?bool
    {
        $rule = $this->getActiveRule($ruleId);
        if ($rule === null) {
            return null;
        }

        $key = $ruleId . ':' . spl_object_id($address);

        return $this->results[$key] ?? $this->validate($ruleId, $rule, $address, $key);
    }

    /**
     * Validate an active rule, storing the result when results are memoized.
     *
     * A rule reached again while it is being validated is a cycle: it is cut as invalid.
     *
     * @param int $ruleId
     * @param Rule $rule
     * @param AbstractModel $address
     * @param string $key result key of the rule and address
     * @return bool
     */
    private function validate(int $ruleId, Rule $rule, AbstractModel $address, string $key): bool
    {
        if (isset($this->validating[$ruleId])) {
            $this->cycleCuts++;
            return false;
        }

        $cycleCuts = $this->cycleCuts;
        $this->validating[$ruleId] = true;
        try {
            $valid = (bool)$rule->validate($address);
        } finally {
            unset($this->validating[$ruleId]);
        }

        // A result reached through a cut cycle depends on where the evaluation started.
        if ($this->results !== null && $cycleCuts === $this->cycleCuts) {
            $this->results[$key] = $valid;
        }

        return $valid;
    }

    /**
     * Run a callback in which each rule result is computed once and reused.
     *
     * Only for a callback that validates a single address that does not change meanwhile,
     * like one rate request: methods and "Shipping Rule" conditions then share the results.
     *
     * @param callable $callback
     * @return mixed callback result
     */
    public function runMemoized(callable $callback)
    {
        if ($this->results !== null) {
            return $callback();
        }

        $this->results = [];
        try {
            return $callback();
        } finally {
            $this->results = null;
        }
    }

    /**
     * First valid rule by priority (lowest sort order, then lowest ID).
     *
     * @param int[] $ruleIds
     * @param AbstractModel $address
     * @return Rule|null
     */
    public function getFirstValidRule(array $ruleIds, AbstractModel $address): ?Rule
    {
        foreach ($this->sortByPriority($ruleIds) as $ruleId) {
            if ($this->isValid($ruleId, $address)) {
                return $this->getActiveRule($ruleId);
            }
        }

        return null;
    }

    /**
     * Rule IDs by priority; rules that are not active go last.
     *
     * @param int[] $ruleIds
     * @return int[]
     */
    public function sortByPriority(array $ruleIds): array
    {
        $ruleIds = array_map('intval', $ruleIds);
        usort($ruleIds, function (int $a, int $b): int {
            $ruleA = $this->getActiveRule($a);
            $ruleB = $this->getActiveRule($b);

            return [$ruleA ? $ruleA->getSortOrder() : PHP_INT_MAX, $a]
                <=> [$ruleB ? $ruleB->getSortOrder() : PHP_INT_MAX, $b];
        });

        return $ruleIds;
    }

    /**
     * Run a callback with exactly the given rules treated as active, enabled or not.
     *
     * @param int[] $ruleIds
     * @param callable $callback
     * @return mixed callback result
     */
    public function runWithActiveRules(array $ruleIds, callable $callback)
    {
        $previous = $this->simulatedRuleIds;
        $previousResults = $this->results;
        $this->simulatedRuleIds = array_map('intval', $ruleIds);
        $this->activeRules = null;
        $this->results = null;
        try {
            return $callback();
        } finally {
            $this->simulatedRuleIds = $previous;
            $this->activeRules = null;
            $this->results = $previousResults;
        }
    }

    /**
     * Get active rule.
     *
     * @param int $ruleId
     * @return Rule|null
     */
    public function getActiveRule(int $ruleId): ?Rule
    {
        if ($this->activeRules === null) {
            $this->activeRules = [];
            if ($this->simulatedRuleIds === []) {
                return null;
            }
            $collection = $this->ruleCollectionFactory->create();
            if ($this->simulatedRuleIds === null) {
                $collection->addActiveFilter();
            } else {
                $collection->addFieldToFilter('main_table.rule_id', ['in' => $this->simulatedRuleIds]);
            }
            // Rules outside their dates count as not active, in the rule tester too.
            $collection->addDateFilter($this->getDate());
            foreach ($collection as $rule) {
                $this->activeRules[(int)$rule->getId()] = $rule;
            }
        }

        return $this->activeRules[$ruleId] ?? null;
    }
}
