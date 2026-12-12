<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import { LogIn } from 'lucide-vue-next'
import CustomerShell from '@/components/promo/CustomerShell.vue'

const props = defineProps<{ claimToken: string | null; redirect: string | null }>()

const form = useForm({
    email: '',
    password: '',
    remember: true,
    claim_token: props.claimToken,
    redirect: props.redirect,
})

function submit() {
    form.post('/customer/login', { onFinish: () => form.reset('password') })
}

const input = 'lc-input'
const registerHref = props.claimToken ? `/customer/register?claim=${props.claimToken}` : '/customer/register'
</script>

<template>
    <Head title="Customer log in" />

    <CustomerShell
        title="Customer log in"
        :subtitle="claimToken ? 'Log in to claim your receipt\'s stamps.' : 'See your details and promo cards.'"
    >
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
                {{ form.processing ? 'Logging in…' : (claimToken ? 'Log in & claim stamps' : 'Log in') }}
            </button>

            <p class="text-center text-sm text-muted-foreground">
                New here?
                <Link :href="registerHref" class="font-semibold text-[var(--lc-amber)] hover:underline">Create an account</Link>
            </p>
        </form>
    </CustomerShell>
</template>
