{{-- Compact Standard KPI Strip --}}
<div class="grid grid-cols-1 md:grid-cols-4 gap-3 aim-stagger">
    <x-kpi-card label="Total Users" :value="number_format($totalUsers)" icon="group" color="navy" />
    <x-kpi-card label="Active Accounts" :value="number_format($activeUsers)" icon="how_to_reg" color="emerald" />
    <x-kpi-card label="Deactivated" :value="number_format($deactivatedUsers)" icon="person_off" color="red" />
    <x-kpi-card label="Linked to HR" :value="number_format($linkedCount)" icon="badge" color="blue" />
</div>
