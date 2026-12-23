<div
    x-data="{}"
    class="callysta-sidebar-footer"
>
    <button
        type="button"
        x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()"
        x-bind:aria-expanded="$store.sidebar.isOpen"
        x-bind:aria-label="$store.sidebar.isOpen ? 'Perkecil sidebar' : 'Perluas sidebar'"
        x-bind:title="$store.sidebar.isOpen ? 'Perkecil sidebar' : 'Perluas sidebar'"
        class="callysta-sidebar-collapse-btn"
    >
        <x-icon name="callysta-sidebar-toggle" aria-hidden="true" style="width: 1.1rem; height: 1.1rem; flex-shrink: 0;" />
        <span x-show="$store.sidebar.isOpen" x-cloak>Perkecil Sidebar</span>
    </button>
</div>
