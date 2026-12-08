<x-filament-panels::page.simple>
    {{-- Seperti pilih bisnis XenPOS: dropdown lini + tombol Masuk. --}}
    <form wire:submit="submit" style="display:flex; flex-direction:column; gap:1.25rem">
        <div style="display:flex; flex-direction:column; gap:.5rem">
            <label for="lineId" style="font-size:.875rem; font-weight:500">Lini bisnis</label>
            <x-filament::input.wrapper :valid="! $errors->has('lineId')">
                <x-filament::input.select id="lineId" wire:model="lineId">
                    @foreach ($lines as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            @error('lineId')
                <p style="font-size:.875rem; color:rgb(220 38 38)">{{ $message }}</p>
            @enderror
        </div>

        <x-filament::button type="submit" class="w-full">
            Masuk
        </x-filament::button>
    </form>
</x-filament-panels::page.simple>
