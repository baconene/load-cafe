<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import { UserPlus } from 'lucide-vue-next'
import CustomerShell from '@/components/promo/CustomerShell.vue'

const props = defineProps<{ claimToken: string | null }>()

const form = useForm({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    claim_token: props.claimToken,
})

function submit() {
    form.post('/customer/register', { onFinish: () => form.reset('password', 'password_confirmation') })
}

const input = 'lc-input'
const loginHref = props.claimToken ? `/customer/login?claim=${props.claimToken}` : '/customer/login'
</script>

<template>
    <Head title="Create your customer account" />

    <CustomerShell
        title="Create your customer account"
        :subtitle="claimToken ? 'Your receipt\'s stamps will be claimed right after you sign up.' : 'Collect stamps and see your promo cards.'"
    >
        <form class="lc-panel lc-rise p-5 sm:p-6 space-y-4" style="animation-delay: 80ms" @submit.prevent="submit">
            <div class="space-y-1">
                <label for="name" class="lc-label">Name</label>
                <input id="name" v-model="form.name" required autofocus autocomplete="name" :class="input" />
                <p v-if="form.errors.name" class="text-xs text-red-300">{{ form.errors.name }}</p>
            </div>
            <div class="space-y-1">
                <label for="email" class="lc-label">Email</label>
                <input id="email" v-model="form.email" type="email" required autocomplete="email" :class="input" />
                <p v-if="form.errors.email" class="text-xs text-red-300">{{ form.errors.email }}</p>
            </div>
            <div class="space-y-1">
                <label for="phone" class="lc-label">Mobile number <span class="text-muted-foreground">(optional)</span></label>
                <input id="phone" v-model="form.phone" type="tel" autocomplete="tel" :class="input" />
                <p v-if="form.errors.phone" class="text-xs text-red-300">{{ form.errors.phone }}</p>
            </div>
            <div class="space-y-1">
                <label for="password" class="lc-label">Password</label>
                <input id="password" v-model="form.password" type="password" required autocomplete="new-password" :class="input" />
                <p v-if="form.errors.password" class="text-xs text-red-300">{{ form.errors.password }}</p>
            </div>
            <div class="space-y-1">
                <label for="password_confirmation" class="lc-label">Confirm password</label>
                <input id="password_confirmation" v-model="form.password_confirmation" type="password" required autocomplete="new-password" :class="input" />
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                class="lc-btn"
            >
                <UserPlus class="h-4 w-4" />
                {{ form.processing ? 'Creating account…' : (claimToken ? 'Sign up & claim stamps' : 'Create account') }}
            </button>

            <p class="text-center text-sm text-muted-foreground">
                Already have an account?
                <Link :href="loginHref" class="font-semibold text-[var(--lc-amber)] hover:underline">Log in</Link>
            </p>
        </form>
    </CustomerShell>
</template>
