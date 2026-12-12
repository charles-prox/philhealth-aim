{{-- Compact Standard KPI Strip --}}
<div class="grid grid-cols-1 md:grid-cols-4 gap-3 aim-stagger">
    <x-kpi-card label="Total Records" :value="number_format($totalCount)" icon="badge" color="navy" />
    <x-kpi-card label="Permanent" :value="number_format($permanentCount)" icon="assignment_turned_in" color="emerald" />
    <x-kpi-card label="Casual" :value="number_format($casualCount)" icon="assignment_ind" color="blue" />
    <x-kpi-card label="Job Orders" :value="number_format($joCount)" icon="engineering" color="amber" />
</div>
