{{-- The accommodation classes as the cabins they are. One dialog adds and renames --}}
@php $retry = $errors->accommodation->any() ? ['id' => old('id'), 'name' => old('name')] : null; @endphp
<div x-data="{
    seat: @js($retry ?? ['id' => null, 'name' => '']),
    gone: { name: '', url: '' },
    open(id) { document.getElementById(id).showModal() },
}" @if ($retry) x-init="$nextTick(() => open('class-dialog'))" @endif>
    <button type="button" class="btn btn-outline" x-on:click="seat = { id: null, name: '' }; open('class-dialog')">Add a class</button>

    @if ($accommodations->isEmpty())
        <x-bo.empty class="mt-5" title="No classes yet" text="Add the first one, such as Economy. A ferry needs a class before it can have fares." />
    @else
        <ul class="bo-rows mt-5">
            @foreach ($accommodations as $class)
                @php
                    $sold = $fares[$class->acc_type] ?? collect();
                    $photo = $sold->pluck('fare_image1')->filter()->first();
                    $used = $sold->isNotEmpty() || \App\Models\Accommodation::isUsed($class->acc_type);
                @endphp
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2.5 sm:px-4">
                    @if ($photo)
                        <img src="{{ asset('ferries/' . $photo) }}" alt="{{ $class->acc_type }} seats" loading="lazy" class="h-14 w-20 shrink-0 rounded-xl object-cover">
                    @else
                        <span class="grid h-14 w-20 shrink-0 place-items-center rounded-xl border-2 border-dashed border-base-300 text-center text-xs text-base-content/60">No photo</span>
                    @endif
                    <div class="min-w-0 flex-1 basis-40">
                        <h3 class="break-words font-display text-lg font-bold leading-tight">{{ $class->acc_type }}</h3>
                        <p class="text-sm tabular-nums text-base-content/70">
                            @if ($sold->isNotEmpty())
                                {{ $sold->pluck('ferries.name')->filter()->unique()->join(', ', ' and ') }}, from {{ $peso($sold->min('price')) }}
                            @else
                                {{ $used ? 'Only on earlier tickets and seats.' : 'Not used, so it can be deleted.' }}
                            @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn btn-outline" aria-label="Rename {{ $class->acc_type }}" x-on:click="seat = @js(['id' => $class->id, 'name' => $class->acc_type]); open('class-dialog')">Rename</button>
                        @unless ($used)
                            <button type="button" class="btn btn-outline btn-error" aria-label="Delete {{ $class->acc_type }}" x-on:click="gone = @js(['name' => $class->acc_type, 'url' => route('admin.accommodation.delete', $class->id)]); open('class-delete')">Delete</button>
                        @endunless
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    <x-bo.dialog id="class-dialog" title="Accommodation class">
        <form method="POST" action="{{ route('admin.accommodation.add') }}" :action="seat.id ? @js(route('admin.accommodation.edit')) : @js(route('admin.accommodation.add'))" class="space-y-5">
            @csrf
            <input type="hidden" name="id" :value="seat.id">
            <div>
                <label for="class-name" class="{{ $field }}">Name</label>
                <input id="class-name" type="text" name="name" x-model="seat.name" required maxlength="40" placeholder="Such as Economy" class="input w-full {{ $retry ? 'input-error' : '' }}" @if ($retry) aria-invalid="true" @endif aria-describedby="class-name-hint">
                @if ($retry) <p role="alert" class="mt-1.5 text-sm font-medium text-error">{{ $errors->accommodation->first() }}</p> @endif
                <p id="class-name-hint" class="mt-1.5 text-sm text-base-content/60">Letters, numbers, spaces and hyphens, starting with a letter from A to Z.</p>
            </div>
            <p x-show="seat.id" class="text-sm text-base-content/70">Fares, seats and tickets that use the old name change with it, earlier trips included.</p>
            <div class="modal-action">
                <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Cancel</button>
                <button type="submit" class="btn btn-primary" x-text="seat.id ? 'Rename class' : 'Add class'">Save class</button>
            </div>
        </form>
    </x-bo.dialog>

    <x-bo.dialog id="class-delete" title="Delete this class?">
        <p class="text-base-content/70"><span class="font-semibold text-base-content" x-text="gone.name"></span> comes off the list and cannot be brought back. No fare, seat or ticket uses it.</p>
        <form method="POST" :action="gone.url" class="modal-action">
            @csrf
            @method('DELETE')
            <button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Keep it</button>
            <button type="submit" class="btn btn-outline btn-error">Delete class</button>
        </form>
    </x-bo.dialog>
</div>
