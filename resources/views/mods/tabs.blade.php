<div class="mb-6 flex flex-wrap items-center gap-2">
    <a href="/mods" class="tab" @if (request()->path() === '/mods') aria-current="page" @endif>Installiert</a>
    <a href="/mods/search" class="tab" @if (is_active('/mods/search')) aria-current="page" @endif>Neue suchen</a>
</div>
