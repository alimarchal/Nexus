{{-- The topics of a guide, without screenshots, as the Help window of a screen loads them when it is first opened. --}}
<div class="bh-main">
    @include('help.topics.'.$guide, ['full' => false, 'guide' => $guide])
</div>
