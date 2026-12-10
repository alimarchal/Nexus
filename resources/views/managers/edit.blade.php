<x-apple-form-page :title="'Edit Manager: '.($manager->division->name ?? 'Division')"
    :crumbs="['User module' => route('user.module'), 'Division managers' => route('managers.index'), 'Edit' => null]"
    :subtitle="'Currently '.($manager->managerUser->name ?? 'not assigned').'.'"
    :back="route('managers.index')" backLabel="Back to Managers" :action="route('managers.update', $manager)" method="PUT"
    cardTitle="Division manager" confirmTitle="Save this assignment?" confirmButton="Save changes">
    @include('managers._fields')
</x-apple-form-page>
