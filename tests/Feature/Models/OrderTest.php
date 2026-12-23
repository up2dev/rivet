<?php

namespace Rivet\Tests\Feature\Models;

use Rivet\Data\Models\Dictionaries\Taxonomy;
use Rivet\Data\Models\Dictionaries\TaxonomyValue;
use Rivet\Tests\TestCase;

class OrderTest extends TestCase
{
    private Taxonomy $taxonomy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->taxonomy = $this->createTaxonomy('SIZE', ['a', 'b', 'c', 'd']);
    }

    public function test_values_are_numbered_by_taxonomy(): void
    {
        $other = $this->createTaxonomy('COLOR', ['x', 'y']);

        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4], $this->orders($this->taxonomy));
        $this->assertSame(['x' => 1, 'y' => 2], $this->orders($other));
    }

    public function test_moving_a_value_shifts_the_others(): void
    {
        $this->value('a')->update(['order' => 3]);
        $this->assertSame(['b' => 1, 'c' => 2, 'a' => 3, 'd' => 4], $this->orders($this->taxonomy));

        $this->value('d')->update(['order' => 1]);
        $this->assertSame(['d' => 1, 'b' => 2, 'c' => 3, 'a' => 4], $this->orders($this->taxonomy));
    }

    public function test_inserting_and_deleting_keep_the_order_continuous(): void
    {
        $value = new TaxonomyValue(['uid' => 'e', 'value' => 'e', 'order' => 2]);
        $value->taxonomy()->associate($this->taxonomy)->save();
        $this->assertSame(['a' => 1, 'e' => 2, 'b' => 3, 'c' => 4, 'd' => 5], $this->orders($this->taxonomy));

        $this->value('b')->delete();
        $this->assertSame(['a' => 1, 'e' => 2, 'c' => 3, 'd' => 4], $this->orders($this->taxonomy));

        $this->value('a')->forceDelete();
        $this->assertSame(['e' => 1, 'c' => 2, 'd' => 3], $this->orders($this->taxonomy));
    }

    private function createTaxonomy(string $uid, array $values): Taxonomy
    {
        $taxonomy = Taxonomy::create(['uid' => $uid, 'name' => $uid, 'is_ordered' => true]);

        foreach ($values as $value) {
            (new TaxonomyValue(['uid' => $value, 'value' => $value]))->taxonomy()->associate($taxonomy)->save();
        }

        return $taxonomy;
    }

    private function value(string $uid): TaxonomyValue
    {
        return TaxonomyValue::firstWhere('uid', $uid);
    }

    private function orders(Taxonomy $taxonomy): array
    {
        return $taxonomy->values()->pluck('order', 'uid')->all();
    }
}
