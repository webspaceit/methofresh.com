<?php
$fmtStatus = static fn($status) => ucwords(str_replace('_', ' ', (string)$status));
?>
<div class="max-w-6xl mx-auto space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-extrabold text-stone-900">WhatsApp Campaigns</h1>
            <p class="mt-1 text-sm text-stone-500">Manage opted-in contacts and send approved WhatsApp templates in small batches.</p>
        </div>
        <a href="<?= e(locale_url('/mf-dashboard/messaging')) ?>" class="text-sm font-semibold text-brand-700 hover:underline">Messaging setup →</a>
    </div>

    <?php if (!$waReady): ?>
    <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">WhatsApp Cloud API is not configured yet. Add the phone number ID and access token in Messaging Setup before sending campaigns.</div>
    <?php endif; ?>

    <div class="grid gap-4 sm:grid-cols-2">
        <section class="rounded-2xl border border-stone-200 bg-white p-5">
            <h2 class="text-lg font-bold text-stone-900">Add a contact</h2>
            <p class="mt-1 text-xs text-stone-500">Only add people who explicitly agreed to receive WhatsApp messages.</p>
            <form method="post" action="<?= e(locale_url('/mf-dashboard/whatsapp-campaigns/contacts')) ?>" class="mt-4 space-y-3">
                <?= csrf_field() ?>
                <input name="name" required maxlength="160" placeholder="Contact name" class="w-full rounded-lg border border-stone-300 px-3 py-2 text-sm">
                <input name="phone" required placeholder="Phone, e.g. 017XXXXXXXX" class="w-full rounded-lg border border-stone-300 px-3 py-2 text-sm">
                <input name="consent_source" required maxlength="190" placeholder="How/where they opted in" class="w-full rounded-lg border border-stone-300 px-3 py-2 text-sm">
                <label class="flex items-start gap-2 text-xs text-stone-600"><input type="checkbox" name="opted_in" value="1" required class="mt-0.5"> I confirm this person explicitly opted in to WhatsApp messages.</label>
                <button class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-bold text-white hover:bg-brand-800">Save opted-in contact</button>
            </form>
        </section>

        <section class="rounded-2xl border border-stone-200 bg-white p-5">
            <h2 class="text-lg font-bold text-stone-900">Import contacts from CSV</h2>
            <p class="mt-1 text-xs text-stone-500">CSV headers: <code>name,phone,opt_in,consent_source,consented_at</code>. Use yes/no and YYYY-MM-DD dates. Opt-outs update existing contacts too.</p>
            <form method="post" enctype="multipart/form-data" action="<?= e(locale_url('/mf-dashboard/whatsapp-campaigns/import')) ?>" class="mt-4 space-y-3">
                <?= csrf_field() ?>
                <input type="file" name="csv" accept=".csv,text/csv" required class="block w-full text-sm text-stone-600">
                <button class="rounded-lg border border-brand-700 px-4 py-2 text-sm font-bold text-brand-800 hover:bg-brand-50">Import CSV</button>
            </form>
            <p class="mt-3 text-xs text-stone-500"><?= (int)$contactCount ?> contacts · <?= (int)$optedInCount ?> opted in</p>
        </section>
    </div>

    <section class="rounded-2xl border border-stone-200 bg-white p-5">
        <h2 class="text-lg font-bold text-stone-900">Create a campaign</h2>
        <p class="mt-1 text-xs text-stone-500">Use a template that Meta has approved for your WhatsApp Business account. Body parameters are sent in order.</p>
        <form method="post" action="<?= e(locale_url('/mf-dashboard/whatsapp-campaigns/create')) ?>" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <?= csrf_field() ?>
            <input name="name" required maxlength="120" placeholder="Campaign name" class="rounded-lg border border-stone-300 px-3 py-2 text-sm lg:col-span-2">
            <input name="template_name" required pattern="[A-Za-z0-9_]{1,60}" placeholder="Approved template name" class="rounded-lg border border-stone-300 px-3 py-2 text-sm lg:col-span-2">
            <select name="language" class="rounded-lg border border-stone-300 bg-white px-3 py-2 text-sm"><option value="bn">Bengali (bn)</option><option value="en">English (en)</option><option value="en_US">English (US)</option></select>
            <button class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-bold text-white hover:bg-brand-800">Save draft</button>
            <input name="param_1" maxlength="1024" placeholder="Template body parameter 1 (optional)" class="rounded-lg border border-stone-300 px-3 py-2 text-sm lg:col-span-3">
            <input name="param_2" maxlength="1024" placeholder="Template body parameter 2 (optional)" class="rounded-lg border border-stone-300 px-3 py-2 text-sm lg:col-span-3">
        </form>
    </section>

    <section class="overflow-hidden rounded-2xl border border-stone-200 bg-white">
        <div class="border-b border-stone-100 px-5 py-4"><h2 class="text-lg font-bold text-stone-900">Campaigns</h2></div>
        <?php if (!$campaigns): ?>
            <p class="p-5 text-sm text-stone-500">No campaigns yet.</p>
        <?php else: ?>
        <div class="divide-y divide-stone-100">
            <?php foreach ($campaigns as $campaign): ?>
            <div class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                <div class="min-w-0">
                    <p class="font-bold text-stone-900"><?= e($campaign['name']) ?></p>
                    <p class="mt-1 text-xs text-stone-500">Template: <?= e($campaign['template_name']) ?> · <?= e($campaign['language']) ?> · <?= e($fmtStatus($campaign['status'])) ?></p>
                    <p class="mt-1 text-xs text-stone-500"><?= (int)($campaign['sent_count'] ?? 0) ?> sent · <?= (int)($campaign['failed_count'] ?? 0) ?> failed · <?= (int)($campaign['pending_count'] ?? 0) ?> pending</p>
                </div>
                <?php if ($waReady && in_array($campaign['status'], ['draft', 'sending'], true)): ?>
                <form method="post" action="<?= e(locale_url('/mf-dashboard/whatsapp-campaigns/' . (int)$campaign['id'] . '/send')) ?>" onsubmit="return confirm('Send up to 5 approved-template messages to opted-in contacts now?')">
                    <?= csrf_field() ?>
                    <button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-800"><?= $campaign['status'] === 'draft' ? 'Start campaign' : 'Send next batch' ?></button>
                </form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <section class="overflow-hidden rounded-2xl border border-stone-200 bg-white">
        <div class="border-b border-stone-100 px-5 py-4"><h2 class="text-lg font-bold text-stone-900">Recent contacts</h2></div>
        <?php if (!$contacts): ?>
            <p class="p-5 text-sm text-stone-500">No contacts imported.</p>
        <?php else: ?>
        <div class="overflow-x-auto"><table class="w-full text-left text-sm">
            <thead class="bg-stone-50 text-xs uppercase text-stone-500"><tr><th class="px-5 py-3">Name</th><th class="px-5 py-3">Phone</th><th class="px-5 py-3">Consent source</th><th class="px-5 py-3">Status</th></tr></thead>
            <tbody class="divide-y divide-stone-100">
            <?php foreach ($contacts as $contact): ?>
            <tr><td class="px-5 py-3 font-medium text-stone-800"><?= e($contact['name']) ?></td><td class="px-5 py-3 text-stone-600"><?= e($contact['phone']) ?></td><td class="px-5 py-3 text-stone-600"><?= e($contact['consent_source'] ?? '—') ?></td><td class="px-5 py-3"><span class="rounded-full px-2 py-1 text-xs font-semibold <?= (int)$contact['opted_in'] === 1 ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-600' ?>"><?= (int)$contact['opted_in'] === 1 ? 'Opted in' : 'Opted out' ?></span></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>
</div>
