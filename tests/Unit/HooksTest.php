<?php

namespace Tests\Unit;

use App\Services\Hooks;
use PHPUnit\Framework\TestCase;

class HooksTest extends TestCase
{
    public function test_a_filter_without_callbacks_returns_the_value_unchanged(): void
    {
        $value = ['a', 'b'];

        $this->assertSame($value, (new Hooks())->filter('nothing', $value, 'extra'));
    }

    public function test_an_action_without_callbacks_does_nothing(): void
    {
        (new Hooks())->action('nothing', 'extra');

        $this->expectNotToPerformAssertions();
    }

    public function test_filters_run_by_priority_then_in_the_order_added(): void
    {
        $hooks = new Hooks();
        $hooks->addFilter('list', fn (string $v) => $v.'c', 20);
        $hooks->addFilter('list', fn (string $v) => $v.'a', 5);
        $hooks->addFilter('list', fn (string $v) => $v.'b1');
        $hooks->addFilter('list', fn (string $v) => $v.'b2');

        $this->assertSame('ab1b2c', $hooks->filter('list', ''));
    }

    public function test_each_filter_receives_the_previous_result_and_the_extra_arguments(): void
    {
        $hooks = new Hooks();
        $seen = [];
        $hooks->addFilter('sum', function (int $value, int $x, string $y) use (&$seen) {
            $seen[] = [$x, $y];

            return $value + $x;
        });
        $hooks->addFilter('sum', fn (int $value, int $x) => $value * $x);

        $this->assertSame(12, $hooks->filter('sum', 1, 3, 'tag'));
        $this->assertSame([[3, 'tag']], $seen);
    }

    public function test_actions_run_by_priority_then_in_the_order_added_with_their_arguments(): void
    {
        $hooks = new Hooks();
        $log = [];
        $hooks->addAction('go', function (string $who) use (&$log) {
            $log[] = "late {$who}";
        }, 99);
        $hooks->addAction('go', function (string $who) use (&$log) {
            $log[] = "first {$who}";
        });
        $hooks->addAction('go', function (string $who) use (&$log) {
            $log[] = "second {$who}";
        });
        $hooks->addAction('go', function (string $who) use (&$log) {
            $log[] = "early {$who}";
        }, 1);

        $hooks->action('go', 'ajay');

        $this->assertSame(['early ajay', 'first ajay', 'second ajay', 'late ajay'], $log);
    }

    public function test_filters_and_actions_with_the_same_name_are_separate(): void
    {
        $hooks = new Hooks();
        $hooks->addAction('shared', function () {
            $this->fail('An action must not run as a filter.');
        });

        $this->assertSame('same', $hooks->filter('shared', 'same'));
    }
}
