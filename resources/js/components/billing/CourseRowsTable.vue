<script setup lang="ts">
import BillingStatusBadge from '@/components/billing/BillingStatusBadge.vue';
import DataTable from '@/components/DataTable.vue';
import { formatForint, formatPercent } from '@/lib/billing';
import type { CourseRow, Totals } from '@/lib/billing';

// Courses with participants, price and amounts: one row per course, price
// and billing status. `invoice` shows the columns of an invoice instead of
// the training and billing status.
defineProps<{ rows: CourseRow[]; totals: Totals; invoice?: boolean }>();
</script>

<template>
    <DataTable>
        <thead>
            <tr>
                <th>Képzés</th>
                <th class="is-num">Résztvevők</th>
                <th v-if="!invoice">Képzés státusza</th>
                <th class="is-num">{{ invoice ? 'Listaár/fő' : 'Listaár' }}</th>
                <th class="is-num">Kedvezmény</th>
                <th v-if="invoice" class="is-num">Egységár/fő</th>
                <th class="is-num">Fizetendő nettó</th>
                <th v-if="invoice" class="is-num">Áfa</th>
                <th class="is-num">Fizetendő bruttó</th>
                <th v-if="!invoice">Számlázási státusz</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="(row, index) in rows" :key="index">
                <td class="font-medium">{{ row.course }}</td>
                <td class="is-num">{{ row.participants }}</td>
                <td v-if="!invoice" class="py-2 text-xs">
                    <div v-for="item in row.training" :key="item.status">
                        <span class="tabular-nums">{{ item.count }}</span>
                        {{ item.label.toLowerCase() }}
                    </div>
                </td>
                <td class="is-num whitespace-nowrap">
                    <span v-if="row.list_price === null" class="text-warning"
                        >Nincs ár</span
                    >
                    <template v-else-if="invoice">{{
                        formatForint(row.list_price)
                    }}</template>
                    <template v-else>
                        {{ row.billable ? formatForint(row.list) : '–' }}
                        <div class="text-xs text-subtle">
                            {{ formatForint(row.list_price) }}/fő
                        </div>
                    </template>
                </td>
                <td class="is-num whitespace-nowrap">
                    <template v-if="invoice || !row.billable">{{
                        formatPercent(row.discount_percent)
                    }}</template>
                    <template v-else>
                        {{ formatForint(row.discount) }}
                        <div class="text-xs text-subtle">
                            {{ formatPercent(row.discount_percent) }}
                        </div>
                    </template>
                </td>
                <td v-if="invoice" class="is-num whitespace-nowrap">
                    {{ formatForint(row.unit_price) }}
                </td>
                <td class="is-num font-medium whitespace-nowrap">
                    {{ row.billable ? formatForint(row.net) : '–' }}
                </td>
                <td v-if="invoice" class="is-num whitespace-nowrap">
                    {{ formatForint(row.vat) }}
                </td>
                <td class="is-num whitespace-nowrap">
                    {{ row.billable ? formatForint(row.gross) : '–' }}
                </td>
                <td v-if="!invoice">
                    <BillingStatusBadge
                        :status="row.status"
                        :label="row.status_label"
                    />
                </td>
            </tr>
            <tr class="font-semibold">
                <td>Összesen</td>
                <td class="is-num">{{ totals.participants }}</td>
                <td v-if="!invoice"></td>
                <td class="is-num whitespace-nowrap">
                    <template v-if="!invoice">{{
                        formatForint(totals.list)
                    }}</template>
                </td>
                <td class="is-num whitespace-nowrap">
                    <template v-if="!invoice">{{
                        formatForint(totals.discount)
                    }}</template>
                </td>
                <td v-if="invoice"></td>
                <td class="is-num whitespace-nowrap">
                    {{ formatForint(totals.net) }}
                </td>
                <td v-if="invoice" class="is-num whitespace-nowrap">
                    {{ formatForint(totals.vat) }}
                </td>
                <td class="is-num whitespace-nowrap">
                    {{ formatForint(totals.gross) }}
                </td>
                <td v-if="!invoice"></td>
            </tr>
        </tbody>
    </DataTable>
</template>
