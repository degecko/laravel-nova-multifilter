<?php

namespace DeGecko\NovaMultiFilter\Tests;

use DeGecko\NovaMultiFilter\MultiFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Nova\Http\Requests\NovaRequest;
use Orchestra\Testbench\TestCase;

class User extends Model
{
    protected $guarded = [];
    public $timestamps = false;
}

class MultiFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['db']->connection()->getSchemaBuilder()->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('status')->default('active');
            $table->integer('permissions')->default(0);
            $table->date('created_at')->nullable();
            $table->date('updated_at')->nullable();
        });

        User::insert([
            ['name' => 'John Doe', 'email' => 'john@example.com', 'status' => 'active', 'permissions' => 3, 'created_at' => '2025-01-15'],
            ['name' => 'Jane Smith', 'email' => 'jane@example.com', 'status' => 'inactive', 'permissions' => 1, 'created_at' => '2025-03-20'],
            ['name' => 'Bob Johnson', 'email' => 'bob@example.com', 'status' => 'active', 'permissions' => 7, 'created_at' => '2025-06-10'],
        ]);
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]);
    }

    protected function newRequest(): NovaRequest
    {
        return NovaRequest::createFrom(request());
    }

    protected function applyFilter(MultiFilter $filter, array $value): Builder
    {
        return $filter->apply($this->newRequest(), User::query(), $value);
    }

    // --- Construction ---

    public function test_it_can_be_instantiated(): void
    {
        $filter = new MultiFilter('Test', ['name' => '%w%']);

        $this->assertInstanceOf(MultiFilter::class, $filter);
    }

    public function test_it_stores_columns(): void
    {
        $columns = ['name' => '%w%', 'status' => ['active', 'inactive']];
        $filter = new MultiFilter('Test', $columns);

        $this->assertEquals($columns, $filter->getFilters());
    }

    public function test_it_serializes_to_json(): void
    {
        $filter = new MultiFilter('Test', ['name' => '%w%']);
        $json = $filter->jsonSerialize();

        $this->assertArrayHasKey('currentValue', $json);
        $this->assertEquals([], $json['currentValue']);
    }

    public function test_defaults_are_serialized(): void
    {
        $filter = (new MultiFilter('Test', ['status' => ['active', 'inactive']]))
            ->defaults(['status' => 'active']);

        $json = $filter->jsonSerialize();

        $this->assertEquals(['status' => 'active'], $json['currentValue']);
    }

    // --- Select dropdown filter ---

    public function test_select_filter(): void
    {
        $filter = new MultiFilter('Test', ['status' => ['active', 'inactive']]);
        $results = $this->applyFilter($filter, ['status' => 'active'])->get();

        $this->assertCount(2, $results);
        $this->assertTrue($results->every(fn($u) => $u->status === 'active'));
    }

    // --- LIKE search filters ---

    public function test_contains_search(): void
    {
        $filter = new MultiFilter('Test', ['email' => '%#%']);
        $results = $this->applyFilter($filter, ['email' => 'john'])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('john@example.com', $results->first()->email);
    }

    public function test_starts_with_search(): void
    {
        $filter = new MultiFilter('Test', ['email' => '#%']);
        $results = $this->applyFilter($filter, ['email' => 'bob'])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('bob@example.com', $results->first()->email);
    }

    public function test_word_boundary_search(): void
    {
        $filter = new MultiFilter('Test', ['name' => '%w%']);
        $results = $this->applyFilter($filter, ['name' => 'Doe'])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('John Doe', $results->first()->name);
    }

    public function test_word_boundary_search_splits_on_non_alnum(): void
    {
        $filter = new MultiFilter('Test', ['name' => '%w%']);
        $results = $this->applyFilter($filter, ['name' => 'John Doe'])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('John Doe', $results->first()->name);
    }

    // --- Date range filters ---

    public function test_date_range_from(): void
    {
        $filter = new MultiFilter('Test', ['created_at' => ['from' => null, 'to' => null]]);
        $results = $this->applyFilter($filter, ['created_at' => ['from' => '2025-03-01', 'to' => null]])->get();

        $this->assertCount(2, $results);
    }

    public function test_date_range_to(): void
    {
        $filter = new MultiFilter('Test', ['created_at' => ['from' => null, 'to' => null]]);
        $results = $this->applyFilter($filter, ['created_at' => ['from' => null, 'to' => '2025-02-01']])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('John Doe', $results->first()->name);
    }

    public function test_date_range_both(): void
    {
        $filter = new MultiFilter('Test', ['created_at' => ['from' => null, 'to' => null]]);
        $results = $this->applyFilter($filter, ['created_at' => ['from' => '2025-02-01', 'to' => '2025-04-01']])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('Jane Smith', $results->first()->name);
    }

    public function test_date_range_empty_is_ignored(): void
    {
        $filter = new MultiFilter('Test', ['created_at' => ['from' => null, 'to' => null]]);
        $results = $this->applyFilter($filter, ['created_at' => ['from' => null, 'to' => null]])->get();

        $this->assertCount(3, $results);
    }

    // --- Bitwise filter ---

    public function test_bitwise_filter(): void
    {
        $filter = new MultiFilter('Test', [
            'permissions' => ['bitwise', ['can_edit' => 1, 'can_delete' => 2, 'can_publish' => 4]],
        ]);

        // Filter for can_publish (4) — only Bob has 7 (1+2+4)
        $results = $this->applyFilter($filter, ['permissions' => 4])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('Bob Johnson', $results->first()->name);
    }

    public function test_bitwise_filter_multiple_match(): void
    {
        $filter = new MultiFilter('Test', [
            'permissions' => ['bitwise', ['can_edit' => 1, 'can_delete' => 2]],
        ]);

        // Filter for can_edit (1) — John (3), Jane (1), Bob (7) all have bit 1
        $results = $this->applyFilter($filter, ['permissions' => 1])->get();

        $this->assertCount(3, $results);
    }

    // --- Custom handlers ---

    public function test_custom_handler(): void
    {
        $filter = (new MultiFilter('Test', [
            'name' => '%w%',
        ]))->handlers([
            'name' => fn($value, $query) => $query->where('name', $value),
        ]);

        // With handler, exact match instead of LIKE
        $results = $this->applyFilter($filter, ['name' => 'John Doe'])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('John Doe', $results->first()->name);
    }

    public function test_handler_overrides_default_behavior(): void
    {
        $filter = (new MultiFilter('Test', [
            'status' => ['active', 'inactive'],
        ]))->handlers([
            'status' => fn($value, $query) => $query->where('status', '!=', $value),
        ]);

        // Handler inverts the logic
        $results = $this->applyFilter($filter, ['status' => 'active'])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('inactive', $results->first()->status);
    }

    // --- Tap ---

    public function test_tap_modifies_query(): void
    {
        $filter = new MultiFilter('Test', ['name' => '%w%'], tap: fn($q) => $q->where('status', 'active'));
        $results = $this->applyFilter($filter, ['name' => 'Doe'])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('John Doe', $results->first()->name);
    }

    public function test_tap_without_filter_values(): void
    {
        $filter = new MultiFilter('Test', ['name' => '%w%'], tap: fn($q) => $q->where('status', 'inactive'));
        $results = $this->applyFilter($filter, [])->get();

        $this->assertCount(1, $results);
        $this->assertEquals('Jane Smith', $results->first()->name);
    }

    // --- Unknown columns ---

    public function test_unknown_columns_are_skipped(): void
    {
        $filter = new MultiFilter('Test', ['name' => '%w%']);
        $results = $this->applyFilter($filter, ['nonexistent' => 'value'])->get();

        $this->assertCount(3, $results);
    }

    // --- Chaining ---

    public function test_fluent_chaining(): void
    {
        $filter = (new MultiFilter('Test', ['name' => '%w%']))
            ->defaults(['name' => 'test'])
            ->handlers(['x' => fn($v, $q) => $q])
            ->log();

        $this->assertInstanceOf(MultiFilter::class, $filter);
    }

    // --- Multiple filters combined ---

    public function test_multiple_columns_combined(): void
    {
        $filter = new MultiFilter('Test', [
            'name' => '%w%',
            'status' => ['active', 'inactive'],
        ]);

        $results = $this->applyFilter($filter, [
            'name' => 'Doe',
            'status' => 'active',
        ])->get();

        // Only John Doe matches both: name LIKE %Doe% AND status = active
        $this->assertCount(1, $results);
        $this->assertEquals('John Doe', $results->first()->name);
    }

    // --- Options method ---

    public function test_options_returns_empty_array(): void
    {
        $filter = new MultiFilter('Test', ['name' => '%w%']);

        $this->assertEquals([], $filter->options($this->newRequest()));
    }
}
