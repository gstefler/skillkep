import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * Role checks for the signed-in user (ADR-0008). The server enforces every
 * rule; these only decide what the UI offers.
 */
export function useRole() {
    const role = computed(() => usePage().props.auth.user.role);

    return {
        role,
        isLearner: computed(() => role.value === 'learner'),
        isCompanyAdmin: computed(() => role.value === 'company_admin'),
        isDistributorAdmin: computed(() => role.value === 'distributor_admin'),
        isSuperAdmin: computed(() => role.value === 'superadmin'),
        /** Superadmins and distributor admins manage companies and their admins. */
        canManageCompanies: computed(
            () =>
                role.value === 'superadmin' ||
                role.value === 'distributor_admin',
        ),
    };
}
