            {{-- Issue #335: what the inputter changed in the last correction, while the corrected form goes back up. A change
                 that no observation names is flagged, so the branch checker and the Regional Officer see it before they
                 send the form on. --}}
            @php $correctionChanges = isset($workflow) ? $workflow->correctionChanges($accountOpeningRequest) : []; @endphp
            @if ($correctionChanges !== [])
                @php $notAsked = collect($correctionChanges)->where('asked', false)->count(); @endphp
                <div class="overflow-hidden bg-white p-4 shadow-xl dark:bg-gray-800 sm:rounded-lg sm:p-6" data-correction-changes data-no-comment>
                    <h3 class="text-base font-bold uppercase tracking-wide text-green-800">Changed in the correction
                        <span class="ms-1 text-xs font-semibold normal-case text-gray-500">{{ count($correctionChanges) }} {{ \Illuminate\Support\Str::plural('change', count($correctionChanges)) }}</span>
                    </h3>
                    @if ($notAsked > 0)
                        <p class="mt-2 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800" data-changes-not-asked>
                            {{ $notAsked }} {{ \Illuminate\Support\Str::plural('change', $notAsked) }} {{ $notAsked === 1 ? 'is' : 'are' }} not named in any observation. Check {{ $notAsked === 1 ? 'it' : 'them' }} before sending the form on.
                        </p>
                    @endif
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="border-b text-left text-xs uppercase text-gray-500">
                                    <th class="py-2 pr-3">Field</th>
                                    <th class="py-2 pr-3">Was</th>
                                    <th class="py-2 pr-3">Now</th>
                                    <th class="py-2 pr-3"><span class="sr-only">Asked for</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($correctionChanges as $change)
                                    <tr class="{{ $change['asked'] ? '' : 'bg-red-50' }}" data-correction-change data-asked="{{ $change['asked'] ? 'yes' : 'no' }}">
                                        <td class="py-2 pr-3 font-semibold">{{ $change['field'] }}</td>
                                        <td class="py-2 pr-3 text-gray-600 break-all">{{ $change['old'] ?? '—' }}</td>
                                        <td class="py-2 pr-3 break-all">{{ $change['new'] ?? '—' }}</td>
                                        <td class="py-2 pr-3 whitespace-nowrap">
                                            @if ($change['asked'])
                                                <span class="ak-status ak-status-green">Asked for</span>
                                            @else
                                                <span class="ak-status ak-status-red">Not asked for</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
