<?php

use App\Models\User;
use App\Support\HelpGuides;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->superAdmin = User::where('email', 'superadmin@example.com')->firstOrFail();
});

test('every guide page shows all its topics in Urdu with the flow', function (string $guide) {
    $response = $this->actingAs($this->superAdmin)->get(route('help.show', $guide))->assertSuccessful();

    foreach (array_keys(HelpGuides::get($guide)['topics']) as $topic) {
        $response->assertSee('data-topic="'.$topic.'"', false);
    }
    $response->assertSee('lang="ur"', false)->assertSee('hf-steps', false);
})->with(array_keys(HelpGuides::all()));

test('the catalog lists only the guides of the modules the user may open', function () {
    $fileUser = User::factory()->create();
    $fileUser->givePermissionTo('view file management systems');

    $this->actingAs($fileUser)->get(route('help.index'))->assertSuccessful()
        ->assertSee('File management')->assertDontSee('Account opening: new form');
    $this->actingAs($fileUser)->get(route('help.show', 'account-opening-new'))->assertForbidden();
    $this->actingAs($fileUser)->get(route('help.show', 'no-such-guide'))->assertNotFound();
});

test('the module screens carry the help window and its button', function () {
    $this->actingAs($this->superAdmin)->get(route('account-openings.index'))->assertSuccessful()
        ->assertSee('data-help-window="account-opening-new"', false)->assertSee('data-help-button', false);
    $this->actingAs($this->superAdmin)->get(route('account-openings.index', ['filter' => ['form_edition' => 'old']]))
        ->assertSee('data-help-window="account-opening-old"', false);
    $this->actingAs($this->superAdmin)->get(route('account-openings.analytics', 'old'))
        ->assertSee('data-help-window="account-opening-old"', false);
    $this->actingAs($this->superAdmin)->get(route('file-management-systems.index'))->assertSuccessful()
        ->assertSee('data-help-window="file-management"', false)->assertSee('data-help-topics="'.route('help.topics', 'file-management').'"', false);
});

test('the help window loads its topics, without screenshots, only for a guide the user may open', function () {
    $this->actingAs($this->superAdmin)->get(route('help.topics', 'account-opening-new'))->assertSuccessful()
        ->assertSee('data-topic="steps"', false)->assertDontSee('<figure>', false);

    $fileUser = User::factory()->create();
    $fileUser->givePermissionTo('view file management systems');
    actAs($this, $fileUser)->get(route('help.topics', 'account-opening-new'))->assertForbidden();
});

test('the guide pages show their screenshots, and no public folder shadows a help URL', function (string $guide) {
    foreach ([route('help.index'), route('help.show', $guide), route('help.topics', $guide)] as $url) {
        expect(file_exists(public_path(ltrim(parse_url($url, PHP_URL_PATH), '/'))))->toBeFalse();
    }

    $screenshots = glob(public_path('help-guides/'.$guide.'/*.png'));
    expect($screenshots)->not->toBeEmpty();

    $response = $this->actingAs($this->superAdmin)->get(route('help.show', $guide))->assertSuccessful();
    foreach ($screenshots as $file) {
        $response->assertSee(asset('help-guides/'.$guide.'/'.basename($file)), false);
    }
})->with(array_keys(HelpGuides::all()));

test('the workflow screens carry the workflow help window', function () {
    foreach ([route('account-openings.inbox'), route('account-openings.desk.board'), route('settings.workflows.index'), route('settings.risk-categories.index'), route('settings.designations.index')] as $url) {
        $this->actingAs($this->superAdmin)->get($url)->assertSuccessful()
            ->assertSee('data-help-window="account-opening-workflow"', false)->assertSee('data-help-button', false);
    }
});

test('the workflow guide never shows the default password of the seeded accounts', function () {
    config(['workflow.default_user_password' => 'password@999']);

    $this->actingAs($this->superAdmin)->get(route('help.show', 'account-opening-workflow'))->assertSuccessful()
        ->assertDontSee('password@999');
});
