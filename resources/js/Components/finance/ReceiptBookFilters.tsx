import { router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { Button } from '@/Components/ui/Button';
import { FilterPanel } from '@/Components/ui/FilterPanel';
import { Input } from '@/Components/ui/Input';
import { Select } from '@/Components/ui/Select';
import type { ReceiptBookFilters as Filters } from '@/types/finance';

interface Props {
    filters: Filters;
    /** Route the filtered list is loaded from. */
    routeName: string;
    /** Services to filter by — only the platform admin's list has this. */
    services?: { id: number; name: string }[];
}

/**
 * Search plus service and usage filters for a receipt book list; every change
 * reloads the list from the server with the filters in the URL.
 */
export function ReceiptBookFilters({ filters, routeName, services }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const active = Boolean(filters.search || filters.status || filters.service);

    function run(next: Partial<Filters>) {
        router.get(route(routeName), { ...filters, search: search || undefined, ...next }, { preserveState: true, preserveScroll: true });
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        run({});
    }

    function clear() {
        setSearch('');
        router.get(route(routeName), {}, { preserveState: true });
    }

    return (
        <div className="p-3" style={{ borderBottom: '1px solid var(--af-border)' }}>
            <FilterPanel active={active}>
                <form onSubmit={submit} className="af-filter-bar af-filter-bar-top">
                    <Input
                        placeholder={services ? 'Search service, book or serial number…' : 'Search book or serial number…'}
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        style={{ maxWidth: '340px' }}
                        help="Type a book number, or any serial number to find the book that contains it."
                    />
                    {services && (
                        <Select value={filters.service ?? ''} onChange={(e) => run({ service: e.target.value || undefined })} style={{ maxWidth: '200px' }}>
                            <option value="">All services</option>
                            {services.map((service) => (
                                <option key={service.id} value={service.id}>
                                    {service.name}
                                </option>
                            ))}
                        </Select>
                    )}
                    <Select value={filters.status ?? ''} onChange={(e) => run({ status: e.target.value || undefined })} style={{ maxWidth: '200px' }}>
                        <option value="">All books</option>
                        <option value="has_unused">Has unused papers</option>
                        <option value="fully_used">Fully used</option>
                        <option value="none_used">Not started (none used)</option>
                    </Select>
                    <Button type="submit" variant="outline">
                        Search
                    </Button>
                    {active && (
                        <Button type="button" variant="ghost" onClick={clear}>
                            Clear
                        </Button>
                    )}
                </form>
            </FilterPanel>
        </div>
    );
}
