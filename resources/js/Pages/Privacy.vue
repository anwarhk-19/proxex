<script setup lang="ts">
import { plural } from '@/format';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import type { Retention } from '@/types';
import { Head } from '@inertiajs/vue3';

defineProps<{ retention: Retention; usesNetworks: boolean; usesGoogle: boolean; contact: string | null }>();
</script>

<template>
    <Head title="Privacy" />
    <PublicLayout>
        <article class="max-w-prose space-y-8 [&_h2]:mb-2 [&_h2]:text-lg [&_h2]:font-semibold [&_p+p]:mt-3">
            <h1 class="text-4xl font-semibold tracking-tight">Privacy</h1>
            <section>
                <h2>Your documents</h2>
                <p>
                    Files you upload are encrypted and can be opened only by you and the shop you sent them to. They are deleted
                    {{ plural(retention.afterPrint, 'minute') }} after the shop confirms printing, or {{ retention.unprinted }} minutes after upload if
                    they aren’t printed. You can delete them yourself at any time.
                </p>
                <p>
                    The shop has no download button, but no website can fully prevent someone from photographing or copying what is on their screen.
                </p>
            </section>
            <section>
                <h2>What we keep</h2>
                <p>
                    You don’t need an account and we don’t ask for your name. After your files are gone we keep the order number, print options, price
                    and times for the shop’s records, and proof that the files were deleted.
                </p>
            </section>
            <section>
                <h2>Cookies</h2>
                <p>We use cookies to keep your files tied to your device and to keep the site secure.</p>
            </section>
            <section>
                <h2>Ads</h2>
                <p>
                    Ads help pay for this service. They are never chosen using your files, and advertisers can’t see your files. We count how often an ad
                    is seen and opened, not who did it.
                </p>
                <p v-if="usesNetworks">
                    Some ads come from advertising companies. They load in a sealed frame that can’t read the page around it, but the company does receive
                    your IP address and browser type.
                </p>
                <p v-if="usesGoogle">
                    Pages without documents may show ads from Google. Google and its partners use cookies there to limit repeats, measure ads and prevent
                    fraud. We ask Google for ads that aren’t personalised. You can read
                    <a href="https://policies.google.com/technologies/partner-sites" rel="noopener" class="font-medium text-brand">how Google uses this information</a>
                    and change your
                    <a href="https://adssettings.google.com" rel="noopener" class="font-medium text-brand">Google ad settings</a>.
                </p>
            </section>
            <section v-if="contact">
                <h2>Questions</h2>
                <p>
                    Write to <a :href="`mailto:${contact}`" class="font-medium text-brand">{{ contact }}</a>.
                </p>
            </section>
        </article>
    </PublicLayout>
</template>
