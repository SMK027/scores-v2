<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

class PaginationPartialTest extends TestCase
{
    private function render(int $page, int $lastPage, array $query = []): string
    {
        return view('partials.pagination', [
            'pagination' => ['page' => $page, 'lastPage' => $lastPage],
            'path' => '/admin/logs',
            'query' => $query,
        ])->render();
    }

    public function test_only_a_window_of_pages_is_linked(): void
    {
        $html = $this->render(800, 1667, ['status' => 'completed', 'empty' => '']);

        preg_match_all('/>(\d+)<\/(?:a|span)>/', $html, $m);
        $this->assertSame(['1', '798', '799', '800', '801', '802', '1667'], $m[1]);
        $this->assertSame(2, substr_count($html, 'pagination-gap'));
        $this->assertStringContainsString('aria-current="page">800<', $html);
        $this->assertStringContainsString('/admin/logs?status=completed&amp;page=799', $html);
        $this->assertStringNotContainsString('empty=', $html);
    }

    public function test_nothing_is_rendered_for_a_single_page(): void
    {
        $this->assertSame('', trim($this->render(1, 1)));
    }

    public function test_edges_have_no_gap_and_no_prev_or_next(): void
    {
        $first = $this->render(1, 3);
        $this->assertStringNotContainsString('rel="prev"', $first);
        $this->assertStringNotContainsString('pagination-gap', $first);

        $last = $this->render(3, 3);
        $this->assertStringNotContainsString('rel="next"', $last);
    }
}
