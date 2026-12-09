<?php

use App\Models\User;
use App\Support\WorkspaceMenu;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * A page on Workspace shows only when the user's role holds a permission its controller accepts.
 */
beforeEach(function (): void {
    foreach (WorkspaceMenu::permissions() as $permission) {
        Permission::firstOrCreate(['name' => $permission]);
    }
    $this->role = Role::firstOrCreate(['name' => 'branch']);
    $this->user = User::factory()->create();
    $this->user->assignRole($this->role);
});

dataset('workspace pages', [
    'AKSIC loan cases' => ['view aksics', 'aksic.index'],
    'AKSIC guide' => ['view aksics', 'aksic.help'],
    'AKSIC claims' => ['view aksic claims', 'aksic-claims.index'],
    'AKSIC budget' => ['view aksic budget', 'aksic-budgets.index'],
    'AKSIC rules' => ['view aksic rules', 'aksic-rules.index'],
    'File management' => ['view file management systems', 'file-management-systems.index'],
    'New file' => ['create file management systems', 'file-management-systems.create'],
    'Archive boxes' => ['manage boxes', 'file-management-systems.boxes'],
    'Account openings' => ['view account openings', 'account-openings.index'],
    'Account opening analytics' => ['view account openings', 'account-openings.analytics'],
    'New account opening' => ['make account openings', 'account-openings.create'],
    'Review referrals' => ['comment account openings', 'account-openings.reviews.inbox'],
    'Operations desk' => ['manage account opening desk', 'account-openings.desk.board'],
]);

test('a workspace page appears only once its permission is granted', function (string $permission, string $routeName): void {
    $url = route($routeName);

    $this->actingAs($this->user)->get(route('workspace.index'))
        ->assertOk()->assertDontSee('href="'.$url.'"', false);

    $this->role->givePermissionTo($permission);

    $this->actingAs($this->user->fresh())->get(route('workspace.index'))
        ->assertOk()->assertSee('href="'.$url.'"', false)
        ->assertSee('href="'.route('workspace.index').'"', false);
})->with('workspace pages');

test('user with no module permission sees an empty state and no Workspace link', function (): void {
    $this->actingAs($this->user)->get(route('workspace.index'))
        ->assertOk()
        ->assertSee('No module has been enabled for your role yet.')
        ->assertDontSee('href="'.route('workspace.index').'"', false);
});

test('mobile navigation shows only modules the user can access', function (): void {
    $this->role->givePermissionTo('view aksics');
    $this->role->givePermissionTo(Permission::firstOrCreate(['name' => 'view reports']));

    $response = $this->actingAs($this->user)->get(route('workspace.index'));

    $response->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $links = new DOMXPath($document)->query('//*[@id="nexus-mobile-navigation"]//a/@href');
    $urls = array_map(fn (DOMNode $link): string => $link->nodeValue, iterator_to_array($links));

    expect($urls)->toContain(route('workspace.index'), route('reports.index'))
        ->not->toContain(route('settings.index'));
});

test('every page on Workspace opens for the super admin', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::where('email', 'superadmin@example.com')->firstOrFail();

    $urls = collect(WorkspaceMenu::categoriesFor($admin))->flatMap(fn (array $category): array => array_column($category['items'], 'url'));

    expect($urls)->toHaveCount(14);
    foreach ($urls as $url) {
        $this->actingAs($admin)->get($url)->assertOk();
    }
});

test('old product links redirect to the same page under workspace', function (string $old, string $new): void {
    $this->get($old)->assertStatus(301)->assertRedirect(url($new));
})->with([
    'the hub' => ['/product', '/workspace'],
    'the hub with a slash' => ['/product/', '/workspace'],
    'a module page' => ['/product/account-openings/inbox', '/workspace/account-openings/inbox'],
    'the plural prefix' => ['/products/complaints', '/workspace/complaints'],
    'with its query' => ['/product/aksic?status=approved&page=2', '/workspace/aksic?page=2&status=approved'],
]);
