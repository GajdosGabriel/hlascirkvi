<template>
    <div v-if="user" class="relative z-10 flex items-center gap-1">
        <bell :user="user" />

        <!-- V lište je len krúžok s fotkou alebo iniciálami, celé meno by na
             mobile rozbilo riadok. Meno je v hlavičke rozbaleného menu. -->
        <button
            type="button"
            class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-blue-100 text-sm font-semibold text-blue-900 ring-2 ring-transparent transition-shadow hover:ring-blue-300 focus:outline-hidden focus-visible:ring-blue-300"
            :class="{ 'ring-blue-300': open }"
            :aria-expanded="open ? 'true' : 'false'"
            :aria-label="'Účet: ' + displayName"
            :title="displayName"
            @click="toggle"
        >
            <img
                v-if="canal?.avatarUrl && canal.avatarUrl !== failedAvatar"
                :src="canal.avatarUrl"
                alt=""
                width="36"
                height="36"
                class="h-full w-full object-cover"
                @error="failedAvatar = canal.avatarUrl"
            />
            <span v-else aria-hidden="true">{{ initials }}</span>
        </button>

        <div
            v-show="open"
            class="absolute right-0 top-full z-50 mt-2 w-56 overflow-hidden rounded-md border border-gray-200 bg-white py-1 text-gray-700 shadow-xl"
        >
            <div class="border-b border-gray-200 px-4 pb-2 pt-1">
                <p class="truncate text-sm font-semibold text-gray-900">{{ displayName }}</p>
                <p v-if="displayName !== user.full_name" class="truncate text-xs text-gray-500">
                    {{ user.full_name }}
                </p>
            </div>

            <template v-if="user.canals?.length > 1 && otherCanals.length">
                <button
                    type="button"
                    class="flex w-full items-center justify-between px-4 py-2 text-left text-sm transition-colors hover:bg-gray-100 hover:text-gray-900"
                    :aria-expanded="channelsOpen ? 'true' : 'false'"
                    @click="channelsOpen = !channelsOpen"
                >
                    Prepnúť kanál
                    <svg
                        class="h-4 w-4 shrink-0 transition-transform"
                        :class="{ 'rotate-180': channelsOpen }"
                        viewBox="0 0 20 20"
                        fill="currentColor"
                        aria-hidden="true"
                    >
                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                    </svg>
                </button>
                <div v-show="channelsOpen">
                    <form
                        v-for="item in otherCanals"
                        :key="item.id"
                        :action="`/dashboard/canals/${item.id}/switch`"
                        method="POST"
                    >
                        <input type="hidden" name="_token" :value="csrfToken" />
                        <input type="hidden" name="_method" value="PUT" />
                        <button
                            type="submit"
                            class="block w-full truncate px-4 py-2 text-left text-sm transition-colors hover:bg-gray-100 hover:text-gray-900"
                        >
                            {{ item.title }}
                        </button>
                    </form>
                </div>
                <hr class="my-1 border-gray-200" />
            </template>

            <a
                v-if="user.isSuperadmin"
                href="/admin/home"
                class="block px-4 py-2 text-sm transition-colors hover:bg-gray-100 hover:text-gray-900"
            >
                Admin
            </a>

            <a
                href="/dashboard"
                class="block px-4 py-2 text-sm transition-colors hover:bg-gray-100 hover:text-gray-900"
            >
                Dashboard
            </a>

            <a
                href="/ulozene"
                class="block px-4 py-2 text-sm transition-colors hover:bg-gray-100 hover:text-gray-900"
            >
                Uložené
            </a>

            <hr class="my-1 border-gray-200" />

            <a
                href="/logout"
                class="block px-4 py-2 text-sm transition-colors hover:bg-gray-100 hover:text-gray-900"
                @click.prevent="logout"
            >
                Odhlásiť
            </a>
        </div>
    </div>
</template>

<script>
import axios from "axios";
import { createdMixin } from "../mixins/createdMixin";
import Bell from "./Bell.vue";

export default {
    components: { Bell },
    mixins: [createdMixin],

    data() {
        return {
            open: false,
            channelsOpen: false,
            user: "",
            canal: null,
            failedAvatar: null,
            csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || ""
        };
    },

    computed: {
        displayName() {
            return this.canal?.title || this.user.full_name || "";
        },

        // Prvé písmená prvých dvoch slov; slová bez písmena či číslice
        // (pomlčky, úvodzovky) sa preskakujú.
        initials() {
            return this.displayName
                .split(/\s+/)
                .map(word => word.match(/[\p{L}\p{N}]/u)?.[0])
                .filter(Boolean)
                .slice(0, 2)
                .join("")
                .toUpperCase() || "?";
        },

        otherCanals() {
            return (this.user.canals || []).filter(item => item.id !== this.user.canal_id);
        }
    },

    methods: {
        toggle: function() {
            this.open = !this.open;
            this.channelsOpen = false;
        },

        logout() {
            document.getElementById("logout-form").submit();
        },

        getUser() {
            axios.get("/api/user").then(response => {
                this.user = response.data;
                this.canal = response.data.canal;
            });
        }
    },

    created() {
        this.getUser();
    }
};
</script>
