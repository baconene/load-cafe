<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft, LogIn } from 'lucide-vue-next'
import CustomerShell from '@/components/promo/CustomerShell.vue'

const form = useForm({
    email: '',
    password: '',
    remember: true,
})

function submit() {
    form.post('/signin', { onFinish: () => form.reset('password') })
}

const input = 'lc-input'
</script>

<template>
    <Head title="Log in" />

    <CustomerShell title="Log in" subtitle="For customers and staff — use the email you signed up with.">
        <Link href="/" class="inline-flex items-center gap-1.5 rounded-full border border-[var(--border)] px-3 py-1 text-xs font-semibold text-[var(--muted-foreground)] transition hover:border-[var(--lc-amber)] hover:text-[var(--foreground)]">
            <ArrowLeft class="h-3.5 w-3.5" /> Back to menu
        </Link>

        <form class="lc-panel lc-rise p-5 sm:p-6 space-y-4" style="animation-delay: 80ms" @submit.prevent="submit">
            <div class="space-y-1">
                <label for="email" class="lc-label">Email</label>
                <input id="email" v-model="form.email" type="email" required autofocus autocomplete="email" :class="input" />
                <p v-if="form.errors.email" class="text-xs text-red-300">{{ form.errors.email }}</p>
            </div>
            <div class="space-y-1">
                <label for="password" class="lc-label">Password</label>
                <input id="password" v-model="form.password" type="password" required autocomplete="current-password" :class="input" />
                <p v-if="form.errors.password" class="text-xs text-red-300">{{ form.errors.password }}</p>
            </div>
            <label class="flex items-center gap-2 text-sm text-[var(--muted-foreground)]">
                <input v-model="form.remember" type="checkbox" class="h-4 w-4 rounded accent-[#cf9a65]" />
                Keep me logged in
            </label>

            <button
                type="submit"
                :disabled="form.processing"
                class="lc-btn"
            >
                <LogIn class="h-4 w-4" />
                {{ form.processing ? 'Logging in…' : 'Log in' }}
            </button>

            <p class="text-center text-sm text-muted-foreground">
                New here?
                <Link href="/customer/register" class="font-semibold text-[var(--lc-amber)] hover:underline">Create a customer account</Link>
                <span class="block text-xs mt-1">to collect stamps on every order.</span>
            </p>
        </form>
    </CustomerShell>
</template>
