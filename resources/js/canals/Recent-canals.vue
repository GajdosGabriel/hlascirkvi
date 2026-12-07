<template>
    <!-- Zámerne nenápadné: skratka pre toho, kto sa vracia, a hľadanie
         kanála pod lupou. -->
    <nav aria-label="Koho hľadáte"
         class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-(--ar-line) bg-white px-4 py-3 text-sm">
        <span class="grow text-xs font-bold uppercase tracking-wider text-gray-500">Koho hľadáte</span>

        <button type="button" class="p-1 text-gray-400 hover:text-gray-900"
                title="Hľadať kanál" aria-label="Hľadať kanál" :aria-expanded="open" @click="toggle">
            <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
        </button>

        <span v-for="canal in canals" :key="canal.id" class="flex w-full min-w-0 items-center gap-1">
            <a :href="url(canal)" :title="canal.title"
               class="grow truncate text-gray-700 hover:text-(--ar-accent) hover:underline">{{ canal.title }}</a>
            <button type="button" class="shrink-0 px-1 text-gray-300 hover:text-gray-900"
                    title="Odstrániť zo zoznamu" :aria-label="'Odstrániť zo zoznamu: ' + canal.title"
                    @click="forget(canal.id)">×</button>
        </span>

        <div v-if="open" class="w-full">
            <input ref="input" v-model="query" type="search" role="combobox" autocomplete="off"
                   class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm"
                   placeholder="Názov kanála…" aria-label="Hľadať kanál" aria-autocomplete="list"
                   aria-controls="recent-canals-results"
                   :aria-expanded="!!results?.length"
                   :aria-activedescendant="active >= 0 ? 'recent-canals-' + active : undefined"
                   @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                   @keydown.enter.prevent="choose" @keydown.esc="toggle">

            <ul v-if="results" id="recent-canals-results" role="listbox" class="mt-1">
                <li v-for="(canal, index) in results" :id="'recent-canals-' + index" :key="canal.id"
                    role="option" :aria-selected="index === active" @mousemove="active = index">
                    <a :href="url(canal)" class="block truncate rounded px-2 py-1"
                       :class="index === active ? 'bg-gray-100 text-(--ar-accent)' : 'text-gray-700'">{{ canal.title }}</a>
                </li>
                <li v-if="!results.length" class="py-1 text-xs text-gray-400">Nič sa nenašlo</li>
            </ul>
        </div>
    </nav>
</template>

<script>
import { forgetCanal, recentCanals } from './recentCanals';

export default {
    data() {
        return {
            canals: recentCanals(),
            open: false,
            query: '',
            // `null` = ešte sa nehľadalo.
            results: null,
            // Šípkami označený výsledok; -1 = žiadny.
            active: -1,
        };
    },

    watch: {
        results() {
            this.active = -1;
        },

        query(value) {
            clearTimeout(this.timer);
            const term = value.trim();
            if (term.length < 2) {
                this.results = null;
                return;
            }
            this.timer = setTimeout(() => this.search(term), 250);
        },
    },

    beforeUnmount() {
        clearTimeout(this.timer);
    },

    methods: {
        url(canal) {
            return window.App.baseUrl + 'organizations/' + canal.id;
        },

        forget(id) {
            forgetCanal(id);
            this.canals = recentCanals();
        },

        async toggle() {
            this.open = !this.open;
            this.query = '';
            if (!this.open) return;
            await this.$nextTick();
            this.$refs.input.focus();
        },

        async search(term) {
            try {
                const { data } = await window.axios.get(window.App.baseUrl + 'api/organization', {
                    params: { search: term },
                });
                // Pomalšia odpoveď na starší výraz nesmie prepísať novšiu.
                if (term === this.query.trim()) this.results = data.data;
            } catch {
                this.results = null;
            }
        },

        // Za posledným sa pokračuje od prvého a naopak.
        move(step) {
            const count = this.results?.length ?? 0;
            if (!count) return;
            this.active = this.active < 0 && step < 0 ? count - 1 : (this.active + step + count) % count;
        },

        // Enter bez označenia otvorí prvý výsledok.
        choose() {
            const canal = this.results?.[Math.max(this.active, 0)];
            if (canal) window.location.href = this.url(canal);
        },
    },
};
</script>
