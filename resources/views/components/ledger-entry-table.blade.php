@props(['entries', 'amounts'])

<div class="overflow-x-auto">
    <table class="w-full min-w-[880px] text-left">
        <thead>
            <tr class="border-b border-line text-[10px] font-medium uppercase tracking-[.09em] text-muted">
                <th scope="col" class="px-5 py-3.5">Journal</th>
                <th scope="col" class="px-4 py-3.5">Merchant</th>
                <th scope="col" class="px-4 py-3.5">Amount / asset</th>
                <th scope="col" class="px-4 py-3.5">Balanced postings</th>
                <th scope="col" class="px-5 py-3.5 text-right">Posted</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-line/70">
            @forelse ($entries as $entry)
                <tr>
                    <td class="px-5 py-4">
                        <span class="block text-xs font-medium text-primary">{{ str($entry->entry_type)->replace('_', ' ')->title() }}</span>
                        <span class="mt-1 block max-w-64 truncate font-mono text-[9px] text-muted" title="{{ $entry->source_reference }}">{{ $entry->source_reference }}</span>
                        <span class="mt-1 block font-mono text-[9px] text-muted">Entry #{{ $entry->id }}</span>
                    </td>
                    <td class="px-4 py-4 text-xs text-secondary">{{ $entry->merchant?->name ?? 'System' }}</td>
                    <td class="px-4 py-4">
                        <span class="block font-mono text-xs tabular-nums text-primary">{{ $amounts[$entry->id] ?? '0' }}</span>
                        <span class="mt-1 block max-w-52 truncate font-mono text-[9px] text-muted" title="{{ $entry->token_contract }}">
                            Chain {{ $entry->chain_id }} · {{ $entry->token_contract }} · {{ $entry->token_decimals }} decimals
                        </span>
                    </td>
                    <td class="px-4 py-4">
                        <div class="space-y-1">
                            @foreach ($entry->postings as $posting)
                                <span class="block text-[10px] text-secondary">
                                    {{ strtoupper($posting->side) }} · {{ $posting->account->bucket }}
                                    · {{ $amounts[$entry->id] ?? '0' }}
                                </span>
                            @endforeach
                        </div>
                    </td>
                    <td class="px-5 py-4 text-right text-[10px] text-muted">{{ $entry->posted_at?->format('M j, H:i:s') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-5 py-10 text-center text-xs text-muted">No posted journal entries.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
