<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime\Pagination;

/**
 * Lazily walks a cursor-paginated endpoint: one HTTP call per page, only when iteration reaches it.
 *
 * @template TPage
 * @template TItem
 * @implements \IteratorAggregate<int, TItem>
 */
final class Paginator implements \IteratorAggregate
{
    /**
     * @param \Closure(?string): TPage $fetch fetches the page starting at the given cursor
     * @param \Closure(TPage): iterable<TItem> $items
     * @param \Closure(TPage): ?string $next cursor of the next page, null on the last one
     */
    public function __construct(
        private readonly \Closure $fetch,
        private readonly \Closure $items,
        private readonly \Closure $next,
        private readonly ?string $startAfter = null,
    ) {
    }

    /** @return \Generator<int, TItem> */
    public function getIterator(): \Generator
    {
        foreach ($this->pages() as $page) {
            yield from ($this->items)($page);
        }
    }

    /** @return \Generator<int, TPage> */
    public function pages(): \Generator
    {
        $after = $this->startAfter;
        do {
            $page = ($this->fetch)($after);
            yield $page;
            $after = ($this->next)($page);
        } while ($after !== null && $after !== '');
    }
}
