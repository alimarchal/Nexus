<x-apple-form-page :title="'Edit Designation: '.$designation->name"
    :crumbs="['Settings' => route('settings.index'), 'Designations' => route('settings.designations.index'), 'Edit' => null]"
    subtitle="Rename it, or choose whether it can still be assigned."
    :back="route('settings.designations.index')" backLabel="Back to Designations" :action="route('settings.designations.update', $designation)" method="PUT"
    cardTitle="Designation" confirmTitle="Save this designation?" confirmButton="Save changes">
    @include('settings.designations._fields')
</x-apple-form-page>
