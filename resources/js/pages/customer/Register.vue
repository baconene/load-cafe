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

const input = 'w-full rounded-md border bg-background px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-primary/40'
const loginHref = props.claimToken ? `/customer/login?claim=${props.claimToken}` : '/customer/login'
</script>

<template>
    <Head title="Create your customer account" />

    <CustomerShell
        title="Create your customer account"
        :subtitle="claimToken ? 'Your receipt\'s stamps will be claimed right after you sign up.' : 'Collect stamps and see your promo cards.'"
    >
        <form class="rounded-xl border bg-card shadow-sm p-5 space-y-4" @submit.prevent="submit">
            <div class="space-y-1">
                <label for="name" class="text-xs font-medium">Name</label>
                <input id="name" v-model="form.name" required autofocus autocomplete="name" :class="input" />
                <p v-if="form.errors.name" class="text-xs text-red-600">{{ form.errors.name }}</p>
            </div>
            <div class="space-y-1">
                <label for="email" class="text-xs font-medium">Email</label>
                <input id="email" v-model="form.email" type="email" required autocomplete="email" :class="input" />
                <p v-if="form.errors.email" class="text-xs text-red-600">{{ form.errors.email }}</p>
            </div>
            <div class="space-y-1">
                <label for="phone" class="text-xs font-medium">Mobile number <span class="text-muted-foreground">(optional)</span></label>
                <input id="phone" v-model="form.phone" type="tel" autocomplete="tel" :class="input" />
                <p v-if="form.errors.phone" class="text-xs text-red-600">{{ form.errors.phone }}</p>
            </div>
            <div class="space-y-1">
                <label for="password" class="text-xs font-medium">Password</label>
                <input id="password" v-model="form.password" type="password" required autocomplete="new-password" :class="input" />
                <p v-if="form.errors.password" class="text-xs text-red-600">{{ form.errors.password }}</p>
            </div>
            <div class="space-y-1">
                <label for="password_confirmation" class="text-xs font-medium">Confirm password</label>
                <input id="password_confirmation" v-model="form.password_confirmation" type="password" required autocomplete="new-password" :class="input" />
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                class="w-full rounded-lg bg-primary px-4 py-3 text-sm font-bold text-primary-foreground shadow-sm flex items-center justify-center gap-2 hover:opacity-90 disabled:opacity-60"
            >
                <UserPlus class="h-4 w-4" />
                {{ form.processing ? 'Creating account…' : (claimToken ? 'Sign up & claim stamps' : 'Create account') }}
            </button>

            <p class="text-center text-sm text-muted-foreground">
                Already have an account?
                <Link :href="loginHref" class="font-semibold text-primary hover:underline">Log in</Link>
            </p>
        </form>
    </CustomerShell>
</template>
