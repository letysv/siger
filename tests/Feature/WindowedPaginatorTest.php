<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\WindowedPaginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WindowedPaginatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_keeps_numbered_pagination_with_one_select_query(): void
    {
        User::factory()->count(25)->create();

        DB::connection()->flushQueryLog();
        DB::connection()->enableQueryLog();

        $paginator = WindowedPaginator::paginate(User::query()->orderBy('id'), 10);
        $queryCount = count(DB::connection()->getQueryLog());

        DB::connection()->disableQueryLog();

        $this->assertSame(1, $queryCount);
        $this->assertSame(25, $paginator->total());
        $this->assertSame(3, $paginator->lastPage());
        $this->assertCount(10, $paginator->items());
    }

    public function test_it_preserves_the_total_when_the_requested_page_is_empty(): void
    {
        User::factory()->count(25)->create();
        Paginator::currentPageResolver(fn (string $pageName): int => 4);

        $paginator = WindowedPaginator::paginate(User::query()->orderBy('id'), 10);

        $this->assertSame(25, $paginator->total());
        $this->assertSame(3, $paginator->lastPage());
        $this->assertSame(4, $paginator->currentPage());
        $this->assertCount(0, $paginator->items());
    }

    public function test_it_preserves_filters_and_does_not_modify_the_original_query(): void
    {
        User::factory()->count(25)->create(['activo' => true]);
        User::factory()->count(5)->create(['activo' => false]);
        Paginator::currentPageResolver(fn (string $pageName): int => $pageName === 'usuarios' ? 2 : 1);
        $query = User::query()->where('activo', true)->orderBy('id');

        $paginator = WindowedPaginator::paginate($query, 10, 'usuarios');

        $this->assertSame(25, $paginator->total());
        $this->assertSame(2, $paginator->currentPage());
        $this->assertSame('usuarios', $paginator->getPageName());
        $this->assertCount(10, $paginator->items());
        $this->assertTrue($paginator->getCollection()->every(fn (User $user): bool => $user->activo));
        $this->assertArrayNotHasKey('window_total', $paginator->items()[0]->getAttributes());
        $this->assertNull($query->getQuery()->limit);
        $this->assertNull($query->getQuery()->offset);
        $this->assertSame(25, $query->count());
    }
}
