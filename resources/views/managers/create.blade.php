<x-apple-form-page title="Assign Division Manager"
    :crumbs="['User module' => route('user.module'), 'Division managers' => route('managers.index'), 'Assign' => null]"
    subtitle="Choose the division and the person who heads it."
    :back="route('managers.index')" backLabel="Back to Managers" :action="route('managers.store')"
    cardTitle="Division manager" confirmTitle="Assign this manager?" confirmButton="Assign manager">
    @include('managers._fields')
</x-apple-form-page>
