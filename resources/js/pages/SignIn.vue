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

const input = 'w-full rounded-md border bg-background px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-primary/40'
</script>

<template>
    <Head title="Log in" />

    <CustomerShell title="Log in" subtitle="For customers and staff — use the email you signed up with.">
        <Link href="/" class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
            <ArrowLeft class="h-4 w-4" /> Back to menu
        </Link>

        <form class="rounded-xl border bg-card shadow-sm p-5 space-y-4" @submit.prevent="submit">
            <div class="space-y-1">
                <label for="email" class="text-xs font-medium">Email</label>
                <input id="email" v-model="form.email" type="email" required autofocus autocomplete="email" :class="input" />
                <p v-if="form.errors.email" class="text-xs text-red-600">{{ form.errors.email }}</p>
            </div>
            <div class="space-y-1">
                <label for="password" class="text-xs font-medium">Password</label>
                <input id="password" v-model="form.password" type="password" required autocomplete="current-password" :class="input" />
                <p v-if="form.errors.password" class="text-xs text-red-600">{{ form.errors.password }}</p>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.remember" type="checkbox" class="rounded border" />
                Keep me logged in
            </label>

            <button
                type="submit"
                :disabled="form.processing"
                class="w-full rounded-lg bg-primary px-4 py-3 text-sm font-bold text-primary-foreground shadow-sm flex items-center justify-center gap-2 hover:opacity-90 disabled:opacity-60"
            >
                <LogIn class="h-4 w-4" />
                {{ form.processing ? 'Logging in…' : 'Log in' }}
            </button>

            <p class="text-center text-sm text-muted-foreground">
                New here?
                <Link href="/customer/register" class="font-semibold text-primary hover:underline">Create a customer account</Link>
                <span class="block text-xs mt-1">to collect stamps on every order.</span>
            </p>
        </form>
    </CustomerShell>
</template>
