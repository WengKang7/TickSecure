import { app, auth } from './firebase-init.js';
import {
    getFunctions, httpsCallable
} from "https://www.gstatic.com/firebasejs/10.8.1/firebase-functions.js";

/**
 * Invokes the same trusted workflow contract in either supported local mode:
 * the normal Firebase callable Functions path (including Emulator Suite), or
 * the explicitly selected XAMPP/PHP bridge. Browser code never receives a
 * service-account credential in either case.
 */
export function usingLocalPhpBackend() {
    return window.tsFirebase?.backend?.mode === 'php';
}

function backendError(payload, fallbackMessage, status) {
    const error = new Error(payload?.error?.message || fallbackMessage);
    error.code = payload?.error?.code || 'backend_error';
    error.status = status;
    return error;
}

async function invokeLocalPhpBackend(request, config) {
    const backend = window.tsFirebase?.backend;
    if (!backend?.compatible || window.tsFirebase?.emulator?.enabled === true) {
        throw new Error(
            'PHP backend mode cannot be used with Firebase Emulator mode. Use either ?firebaseEmulator=1 or ?firebaseBackend=php, not both.'
        );
    }
    const publicRead = ['checkPasswordResetEmail', 'getEventAvailability'].includes(config.name);
    if (!auth.currentUser && !publicRead) {
        throw new Error('You must be signed in.');
    }
    if (!backend.endpoint) {
        throw new Error('The local PHP backend endpoint is not configured.');
    }

    const headers = { 'Content-Type': 'application/json' };
    if (!publicRead) {
        headers.Authorization = `Bearer ${await auth.currentUser.getIdToken()}`;
    }
    let response;
    try {
        response = await fetch(backend.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers,
            body: JSON.stringify({ action: config.name, data: request })
        });
    } catch (_) {
        throw new Error('The ticket service could not be reached. Please try again.');
    }

    let payload = null;
    try {
        payload = await response.json();
    } catch (_) {
        throw new Error('The ticket service returned an invalid response.');
    }
    if (!response.ok || payload?.error) {
        throw backendError(payload, 'The ticket service rejected this request.', response.status);
    }
    return payload?.data || {};
}

/** @param {{name: string, region?: string, backend?: 'php'}} config */
export async function invokeTrustedBackend(request, config) {
    if (!config?.name) {
        throw new Error('The secure backend action is not configured.');
    }
    const localDemoCheckout = ['localhost', '127.0.0.1', '[::1]'].includes(window.location.hostname)
        && window.tsFirebase?.emulator?.enabled !== true
        && ['getSeatWaitlistOffers', 'createNotification', 'submitEventForReview', 'checkEventContent', 'moderateEvent', 'manageAdminAccount', 'getEventAvailability', 'getSeatMap', 'joinSeatWaitlist', 'leaveSeatWaitlist', 'holdSelectedSeats', 'reserveSeats', 'releaseSeatReservation', 'checkout',
            'createResaleListing', 'updateResalePrice', 'cancelResaleListing', 'suspendResaleListing', 'purchaseResale', 'transferTicket', 'getTicketTransfers',
            'getBlockchainSettings', 'configureBlockchain', 'prepareBlockchainOperation', 'verifyBlockchainOperation',
            'getBuyerBlockchainOperations', 'getOrganizerBlockchainOperations', 'getDemoFundingSettings', 'getDemoFundingChallenge', 'claimDemoFunding', 'retryDemoFunding'].includes(config.name);
    const hostedCheckout = window.location.hostname === 'ticksecure.onrender.com'
        && window.tsFirebase?.emulator?.enabled !== true
        && ['checkPasswordResetEmail', 'getSeatWaitlistOffers', 'createNotification', 'getEventAvailability', 'getSeatMap', 'joinSeatWaitlist', 'leaveSeatWaitlist', 'holdSelectedSeats', 'reserveSeats', 'releaseSeatReservation', 'checkout',
            'submitEventForReview', 'checkEventContent', 'moderateEvent', 'manageAdminAccount', 'transferTicket', 'getTicketTransfers',
            'createResaleListing', 'updateResalePrice', 'cancelResaleListing', 'suspendResaleListing', 'purchaseResale',
            'getBlockchainSettings', 'configureBlockchain', 'prepareBlockchainOperation', 'verifyBlockchainOperation',
            'getBuyerBlockchainOperations', 'getOrganizerBlockchainOperations', 'getDemoFundingSettings',
            'getDemoFundingChallenge', 'claimDemoFunding', 'retryDemoFunding'].includes(config.name);
    if (config.backend === 'php' || usingLocalPhpBackend() || localDemoCheckout || hostedCheckout) {
        return invokeLocalPhpBackend(request, config);
    }

    const functions = config.region ? getFunctions(app, config.region) : getFunctions(app);
    const invoke = httpsCallable(functions, config.name);
    const result = await invoke(request);
    return result?.data || {};
}
