<?php

namespace App\Ordering;

use InvalidArgumentException;

/** Which pages to print, written like "1-3, 5". */
final readonly class PageSelection
{
    /** @param non-empty-list<int> $pages in order, without repeats */
    private function __construct(public array $pages, private int $pageCount) {}

    public static function parse(?string $text, int $pageCount): self
    {
        $text = preg_replace('/\s+/', '', (string) $text) ?? '';

        if ($text === '') {
            return new self(range(1, max(1, $pageCount)), $pageCount);
        }

        if (strlen($text) > 200 || preg_match('/^\d{1,5}(-\d{1,5})?(,\d{1,5}(-\d{1,5})?)*$/', $text) !== 1) {
            throw new InvalidArgumentException('Write pages like 1-3, 5.');
        }

        $pages = [];

        foreach (explode(',', $text) as $part) {
            [$from, $to] = array_map(intval(...), explode('-', $part)) + [1 => (int) $part];

            // Checked before the range is built, so a huge number cannot use up memory.
            if ($from < 1 || $to > $pageCount || $from > $to) {
                throw new InvalidArgumentException("Choose pages between 1 and {$pageCount}.");
            }

            foreach (range($from, $to) as $page) {
                $pages[$page] = $page;
            }
        }

        ksort($pages);

        /** @var non-empty-list<int> $list */
        $list = array_values($pages);

        return new self($list, $pageCount);
    }

    public function count(): int
    {
        return count($this->pages);
    }

    /** The shortest way to write it, or null for every page. */
    public function toText(): ?string
    {
        if ($this->count() === $this->pageCount) {
            return null;
        }

        $parts = [];
        $start = $previous = $this->pages[0];

        foreach ([...array_slice($this->pages, 1), null] as $page) {
            if ($page !== null && $page === $previous + 1) {
                $previous = $page;

                continue;
            }

            $parts[] = $start === $previous ? "{$start}" : "{$start}-{$previous}";
            $start = $previous = $page ?? 0;
        }

        return implode(',', $parts);
    }
}
