<?php

namespace App\Domain\Catalogue;

use App\Models\Category;

/** Whole category tree in memory for one request. */
class CategoryTree
{
    private ?array $rows = null;

    public function rows(): array { return $this->rows ??= Category::orderBy('position')->orderBy('id')->get()->keyBy('id')->all(); }

    public function flush(): void { $this->rows = null; }

    /** The category and everything below it. */
    public function descendants(int $id): array
    {
        $out = [$id];
        for ($i = 0; $i < count($out); $i++) {
            foreach ($this->rows() as $r) {
                if ($r->parent_id === $out[$i]) {
                    $out[] = $r->id;
                }
            }
        }

        return $out;
    }

    /** The category and everything above it, nearest first. */
    public function ancestors(int $id): array
    {
        $out = [];
        while ($id && isset($this->rows()[$id]) && ! in_array($id, $out, true)) {
            $out[] = $id;
            $id = $this->rows()[$id]->parent_id;
        }

        return $out;
    }

    public function visibleIds(): array
    {
        return array_values(array_filter(array_keys($this->rows()), fn ($id) => ! array_filter($this->ancestors($id), fn ($a) => ! $this->rows()[$a]->is_visible)));
    }
}
