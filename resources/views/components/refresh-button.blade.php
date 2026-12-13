{{-- Submits the hidden refresh form in the app layout; works without JavaScript too. --}}
<button type="submit" form="refresh-form" class="flex items-center gap-2 rounded-lg border border-gray-200 px-3.5 py-2.5 text-sm hover:border-gray-300 disabled:cursor-not-allowed disabled:opacity-50">
    <x-icon name="refresh" /> <span data-refresh-button-label>Perbarui</span>
</button>
