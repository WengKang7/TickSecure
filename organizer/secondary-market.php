<?php
require_once __DIR__ . '/../shared/ui.php';
ob_start();
?>
<style>
.ts-resale-row-actions { display: flex; align-items: center; justify-content: flex-end; gap: 8px; white-space: nowrap; }
#resale-details { width: min(760px, calc(100vw - 32px)); max-height: 85vh; overflow: auto; border: 1px solid #ddd; border-radius: 16px; padding: 24px; }
#resale-details::backdrop { background: rgb(0 0 0 / 45%); }
#resale-details h2 { font-size: 24px; margin: 0 0 8px; }
#resale-details h3 { font-size: 17px; margin: 24px 0 8px; }
#resale-details dl { margin: 0; }
#resale-details .ts-resale-detail-row { display: grid; grid-template-columns: minmax(120px, 1fr) minmax(0, 2fr); gap: 16px; padding: 10px 0; border-bottom: 1px solid #eee; }
#resale-details dt { color: #586579; }
#resale-details dd { margin: 0; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
#resale-details form { display: flex; justify-content: flex-end; margin-top: 24px; }
@media (max-width: 480px) { #resale-details .ts-resale-detail-row { grid-template-columns: 1fr; gap: 4px; } }
</style>

<?=ts_page_head('Resale Monitoring', 'Review marketplace listings, policy compliance, and enforcement actions for your own events.', '<button class="ts-btn ts-btn-secondary" type="button" id="resale-refresh">Refresh</button>')?>
<div class="ts-grid-3 mb-24">
    <div class="ts-card ts-kpi">
        <div class="ts-kpi-top"><span>Active Listings</span><span class="ts-kpi-icon"><?=ts_icon('ticket')?></span></div>
        <div class="ts-kpi-value" id="resale-kpi-active">—</div>
        <div class="ts-kpi-label">Official marketplace</div>
    </div>
    <div class="ts-card ts-kpi">
        <div class="ts-kpi-top"><span>Review Flags</span><span class="ts-kpi-icon"><?=ts_icon('flag')?></span></div>
        <div class="ts-kpi-value" id="resale-kpi-flags">—</div>
        <div class="ts-kpi-label">Require organizer review</div>
    </div>
    <div class="ts-card ts-kpi">
        <div class="ts-kpi-top"><span>Suspended Listings</span><span class="ts-kpi-icon"><?=ts_icon('shield')?></span></div>
        <div class="ts-kpi-value" id="resale-kpi-suspended">—</div>
        <div class="ts-kpi-label">Removed from the marketplace</div>
    </div>
</div>
<div class="ts-card">
    <div class="ts-filter-bar">
        <div class="ts-input-wrap ts-search">
            <?=ts_icon('search')?><input class="ts-input" id="resale-search" placeholder="Event, ticket, seller, buyer, or wallet">
        </div>
        <select class="ts-select" id="resale-risk-filter">
            <option value="ALL">All risk states</option>
            <option value="FLAGGED">Flagged</option>
            <option value="COMPLIANT">Compliant</option>
        </select>
    </div>
    <div class="ts-table-wrap">
        <table class="ts-table">
            <thead>
                <tr>
                    <th>Ticket</th>
                    <th>Event</th>
                    <th>Seller</th>
                    <th>Buyer</th>
                    <th>Original</th>
                    <th>Resale</th>
                    <th>Maximum</th>
                    <th>Status</th>
                    <th>Risk</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="resale-table-body">
                <tr><td colspan="10" class="text-center secondary" style="padding:40px">Loading…</td></tr>
            </tbody>
        </table>
    </div>
</div>

<dialog id="resale-details" aria-labelledby="resale-details-title">
    <h2 id="resale-details-title">Resale transaction details</h2>
    <p class="small secondary">Recorded marketplace information for your event. Ticket payments are simulated.</p>
    <div id="resale-details-content"></div>
    <form method="dialog"><button type="submit" class="ts-btn ts-btn-primary">Close</button></form>
</dialog>

<script type="module">
const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, character => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
}[character]));

const amount = value => {
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : 0;
};

const currency = value => `RM${amount(value).toFixed(2)}`;

const abbreviated = value => {
    const text = String(value || '');
    if (!text) return '—';
    return text.length > 14 ? `${text.slice(0, 6)}…${text.slice(-4)}` : text;
};

let resaleViewVersion = 0;
window.addEventListener('ts-auth-ready', async authEvent => {
    const detailsDialog = document.getElementById('resale-details');
    const detailsContent = document.getElementById('resale-details-content');
    if (detailsDialog.open) detailsDialog.close();
    detailsContent.replaceChildren();
    const version = ++resaleViewVersion;
    const profile = authEvent.detail;
    if (profile?.role !== 'organizer' || profile.status !== 'active') return;
    const current = () => version === resaleViewVersion && window.tsCurrentUser?.uid === profile.uid
        && window.tsCurrentUser?.role === 'organizer' && window.tsCurrentUser?.status === 'active';

    const tableBody = document.getElementById('resale-table-body');
    const searchInput = document.getElementById('resale-search');
    const riskFilter = document.getElementById('resale-risk-filter');
    const refreshButton = document.getElementById('resale-refresh');
    let listings = [];

    const recorded = value => value === undefined || value === null || value === '' ? 'Not recorded' : String(value);
    const recordedMoney = value => value === undefined || value === null || value === '' || !Number.isFinite(Number(value)) ? 'Not recorded' : currency(value);
    const recordedDate = value => {
        if (!value) return 'Not recorded';
        const date = typeof value.toDate === 'function' ? value.toDate() : new Date(value);
        return Number.isNaN(date.getTime()) ? 'Not recorded' : date.toLocaleString('en-MY', { timeZone: 'Asia/Kuala_Lumpur' });
    };
    const detailSection = (title, fields) => `<h3>${escapeHtml(title)}</h3><dl>${fields.map(([label, value]) => `<div class="ts-resale-detail-row"><dt>${escapeHtml(label)}</dt><dd>${escapeHtml(recorded(value))}</dd></div>`).join('')}</dl>`;
    const showDetails = listing => {
        if (!current() || listing.organizerUid !== profile.uid) return;
        detailsContent.innerHTML = detailSection('Event and ticket', [
            ['Listing ID', listing.id], ['Event', listing.eventName], ['Event ID', listing.eventId],
            ['Ticket ID', listing.ticketId], ['Category', listing.categoryName], ['Section', listing.sectionId], ['Seat', listing.seatId]
        ]) + detailSection('Seller and buyer', [
            ['Seller account ID', listing.sellerUid], ['Seller wallet', listing.sellerWallet],
            ['Buyer account ID', listing.buyerUid || 'No buyer recorded'], ['Buyer wallet', listing.buyerWallet]
        ]) + detailSection('Pricing and policy', [
            ['Original ticket price', recordedMoney(listing.originalPrice)], ['Resale ticket price', recordedMoney(listing.resalePrice)],
            ['Maximum allowed price', recordedMoney(listing.maxAllowedPrice)], ['Recorded compliance', listing.ruleCompliance],
            ['Risk flag', listing.riskFlag || 'No risk flag recorded'],
            ['Suspension reason', String(listing.status).toUpperCase() === 'SUSPENDED' ? listing.riskFlag : 'Not applicable']
        ]) + detailSection('Status and dates', [
            ['Listing status', listing.status], ['Recorded payment status', listing.paymentStatus],
            ['Listed (Malaysia time)', recordedDate(listing.createdAt)], ['Last updated (Malaysia time)', recordedDate(listing.updatedAt)],
            ['Completed (Malaysia time)', recordedDate(listing.completedAt)]
        ]);
        detailsDialog.showModal();
    };

    const isFlagged = listing => {
        const compliance = String(listing.ruleCompliance || '').toUpperCase();
        return compliance === 'VIOLATION' || Boolean(String(listing.riskFlag || '').trim());
    };

    const updateMetrics = () => {
        document.getElementById('resale-kpi-active').textContent = listings.filter(listing => String(listing.status || '').toUpperCase() === 'ACTIVE').length;
        document.getElementById('resale-kpi-flags').textContent = listings.filter(isFlagged).length;
        document.getElementById('resale-kpi-suspended').textContent = listings.filter(listing => String(listing.status || '').toUpperCase() === 'SUSPENDED').length;
    };

    const visibleListings = () => {
        const query = searchInput.value.trim().toLowerCase();
        const selectedRisk = riskFilter.value;
        return listings.filter(listing => {
            const searchable = [
                listing.ticketId,
                listing.eventName,
                listing.eventId,
                listing.sellerUid,
                listing.sellerWallet,
                listing.buyerUid,
                listing.buyerWallet,
                listing.categoryName,
                listing.seatId
            ].join(' ').toLowerCase();
            const matchesQuery = !query || searchable.includes(query);
            const flagged = isFlagged(listing);
            const matchesRisk = selectedRisk === 'ALL'
                || (selectedRisk === 'FLAGGED' && flagged)
                || (selectedRisk === 'COMPLIANT' && !flagged);
            return matchesQuery && matchesRisk;
        });
    };

    const renderListings = () => {
        if (!current()) return;
        const filtered = visibleListings();
        if (!filtered.length) {
            tableBody.innerHTML = '<tr><td colspan="10" class="text-center secondary" style="padding:40px">No resale listings match the selected filters.</td></tr>';
            return;
        }

        tableBody.innerHTML = filtered.map(listing => {
            const status = String(listing.status || 'UNKNOWN').toUpperCase();
            const statusTone = {
                ACTIVE: 'success',
                SOLD: 'info',
                SUSPENDED: 'error',
                CANCELLED: 'neutral'
            }[status] || 'neutral';
            const flagged = isFlagged(listing);
            const riskLabel = listing.riskFlag || (flagged ? 'Policy violation' : 'Compliant');
            const riskTone = flagged ? 'warning' : 'success';
            const seller = abbreviated(listing.sellerWallet || listing.sellerUid);
            const buyer = abbreviated(listing.buyerWallet || listing.buyerUid);

            return `
                <tr>
                    <td class="cell-title">${escapeHtml(listing.ticketId || '—')}</td>
                    <td>${escapeHtml(listing.eventName || listing.eventId || '—')}</td>
                    <td class="ts-wallet-id">${escapeHtml(seller)}</td>
                    <td class="ts-wallet-id">${escapeHtml(buyer)}</td>
                    <td>${currency(listing.originalPrice)}</td>
                    <td>${currency(listing.resalePrice)}</td>
                    <td>${listing.maxAllowedPrice ? currency(listing.maxAllowedPrice) : 'Not configured'}</td>
                    <td><span class="ts-chip ts-chip-${statusTone}">${escapeHtml(status)}</span></td>
                    <td><span class="ts-chip ts-chip-${riskTone}">${escapeHtml(riskLabel)}</span></td>
                    <td><div class="ts-resale-row-actions"><button class="ts-btn ts-btn-secondary ts-btn-sm action-details" type="button" data-id="${escapeHtml(listing.id)}">Show details</button>${status === 'ACTIVE'
                        ? `<button class="ts-btn ts-btn-danger ts-btn-sm action-suspend" type="button" data-id="${escapeHtml(listing.id)}">Suspend</button>`
                        : ''}</div></td>
                </tr>`;
        }).join('');

        tableBody.querySelectorAll('.action-details').forEach(button => {
            button.addEventListener('click', () => {
                const listing = listings.find(item => item.id === button.dataset.id);
                if (listing) showDetails(listing);
            });
        });

        tableBody.querySelectorAll('.action-suspend').forEach(button => {
            button.addEventListener('click', async () => {
                if (button.disabled || !current()) return;
                const listing = listings.find(item => item.id === button.dataset.id);
                if (!listing || listing.status !== 'ACTIVE') return;
                const decision = await window.tsConfirmDecision({
                    title: 'Suspend this resale listing?',
                    message: 'Buyers will no longer be able to purchase this listing while it is suspended. The seller will be notified of the reason.',
                    label: 'Suspend Listing', tone: 'danger',
                    subject: listing.eventName || 'Selected resale listing',
                    details: [['Ticket category', listing.categoryName || 'Not provided'], ['Listing ID', button.dataset.id]],
                    fields: [{ name: 'reason', label: 'Reason', maxLength: 1000 }]
                });
                if (!decision || !current()) return;

                button.disabled = true;
                button.textContent = 'Suspending…';
                try {
                    await window.tsResale.suspendListing(button.dataset.id, decision.reason);
                    await loadListings();
                } catch (error) {
                    console.error('Unable to suspend resale listing:', error);
                    window.alert(error?.message || 'The listing could not be suspended.');
                    button.disabled = false;
                    button.textContent = 'Suspend';
                }
            });
        });
    };

    const loadListings = async () => {
        if (!current()) return;
        if (detailsDialog.open) detailsDialog.close();
        detailsContent.replaceChildren();
        tableBody.innerHTML = '<tr><td colspan="10" class="text-center secondary" style="padding:40px">Loading…</td></tr>';
        refreshButton.disabled = true;
        try {
            if (!window.tsResale) throw new Error('Resale services are still loading.');
            const loaded = await window.tsResale.getListings({ organizerUid: profile.uid });
            if (!current()) return;
            listings = loaded;
            updateMetrics();
            renderListings();
        } catch (error) {
            if (!current()) return;
            console.error('Unable to load resale listings:', error);
            tableBody.innerHTML = `<tr><td colspan="10" class="text-center" style="padding:40px;color:var(--ts-danger)">${escapeHtml(error?.message || 'Failed to load resale listings.')}</td></tr>`;
        } finally {
            if (current()) refreshButton.disabled = false;
        }
    };

    searchInput.addEventListener('input', renderListings);
    riskFilter.addEventListener('change', renderListings);
    refreshButton.addEventListener('click', loadListings);
    await loadListings();
});
</script>

<?php
$content = ob_get_clean();
render_dashboard_page('organizer', 'Resale Monitoring', 'secondary', $content, '..', '');
?>
