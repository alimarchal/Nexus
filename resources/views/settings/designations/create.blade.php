<x-apple-form-page title="Add Designation"
    :crumbs="['Settings' => route('settings.index'), 'Designations' => route('settings.designations.index'), 'Add' => null]"
    subtitle="A job title staff can hold."
    :back="route('settings.designations.index')" backLabel="Back to Designations" :action="route('settings.designations.store')"
    cardTitle="Designation" confirmTitle="Add this designation?" confirmButton="Add designation">
    @include('settings.designations._fields')
</x-apple-form-page>
