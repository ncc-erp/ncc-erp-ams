<?php

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Consumable;
use App\Models\DigitalSignatures;
use App\Models\Location;
use App\Models\Statuslabel;
use App\Models\Tool;
use App\Models\User;
use Faker\Factory;

class ApiDashboardCest
{
    protected $faker;
    protected $user;
    public function _before(ApiTester $I)
    {
        $this->faker = Factory::create();
        $this->user = User::factory()->create();
        $I->haveHttpHeader('Accept', 'application/json');
        $I->amBearerAuthenticated($I->getToken($this->user));
    }

    // tests
    public function dashboard(ApiTester $I)
    {
        $I->wantTo("get information for dashboard");
        //load dashboard success
        $I->sendGET('dashboard');
        $I->seeResponseIsJson();
        $I->seeResponseCodeIs(200);

        //load dashboard fail
        $this->user->permissions = json_encode(['assets.view' => true]);
        $this->user->save();
        $I->sendGET('dashboard');
        $response = json_decode($I->grabResponse());
        $I->seeResponseCodeIs(401);
        $I->assertEquals(trans('admin/dashboard/message.not_permission'), $response->messages);
    }

    public function dashboardCountsByLocationCategoryAndStatus(ApiTester $I)
    {
        $I->wantTo("get dashboard counts by location, category and status");

        $locationA = Location::factory()->create();
        $locationB = Location::factory()->create();
        $assetCategory = Category::factory()->create(['category_type' => 'asset']);
        $toolCategory = Category::factory()->create(['category_type' => 'tool']);
        $signatureCategory = Category::factory()->create(['category_type' => 'taxtoken']);
        $accessoryCategory = Category::factory()->create(['category_type' => 'accessory']);
        $consumableCategory = Category::factory()->create(['category_type' => 'consumable']);
        $model = AssetModel::factory()->create(['category_id' => $assetCategory->id]);
        $statusX = Statuslabel::factory()->create();
        $statusY = Statuslabel::factory()->create();

        $createAsset = function ($location, $status, $purchaseDate, $isExternal = false) use ($model) {
            return Asset::factory()->create([
                'model_id' => $model->id,
                'status_id' => $status->id,
                'rtd_location_id' => $location->id,
                'asset_tag' => uniqid('dashboard-', true),
                'purchase_date' => $purchaseDate,
                'maintenance_date' => null,
                'is_external' => $isExternal,
            ]);
        };
        $createAsset($locationA, $statusX, '2026-01-01');
        $createAsset($locationA, $statusX, '2026-01-31');
        $createAsset($locationA, $statusY, '2026-01-15');
        $createAsset($locationA, $statusX, '2026-02-01');
        $createAsset($locationA, $statusX, '2026-01-10')->delete();
        $createAsset($locationA, $statusY, '2026-01-10', true);
        $createAsset($locationB, $statusY, '2026-01-20');

        Tool::factory()->create([
            'category_id' => $toolCategory->id,
            'location_id' => $locationA->id,
            'status_id' => $statusX->id,
            'purchase_date' => '2026-01-05',
        ]);
        DigitalSignatures::factory()->create([
            'category_id' => $signatureCategory->id,
            'location_id' => $locationA->id,
            'status_id' => $statusY->id,
            'purchase_date' => '2026-01-05',
        ]);
        Accessory::factory()->count(2)->create([
            'name' => $this->faker->word,
            'qty' => 1,
            'category_id' => $accessoryCategory->id,
            'location_id' => $locationA->id,
            'purchase_date' => '2026-01-05',
        ]);
        Consumable::factory()->create([
            'name' => $this->faker->word,
            'category_id' => $consumableCategory->id,
            'location_id' => $locationA->id,
            'purchase_date' => '2026-01-05',
            'maintenance_date' => null,
        ]);

        $findCategory = function ($payload, $locationId, $category) {
            $location = collect($payload)->firstWhere('id', $locationId);
            return collect($location['categories'])->firstWhere('id', $category->id);
        };
        $findStatus = function ($category, $status) {
            return collect($category['status_labels'])->firstWhere('id', $status->id);
        };

        $I->sendGET('dashboard', [
            'purchase_date_from' => '2026-01-01',
            'purchase_date_to' => '2026-01-31',
        ]);
        $I->seeResponseCodeIs(200);
        $payload = json_decode($I->grabResponse(), true)['payload'];

        $location = collect($payload)->firstWhere('id', $locationA->id);
        $I->assertEquals(3, $location['assets_count']);
        $I->assertEquals(1, $location['client_assets_count']);

        $assets = $findCategory($payload, $locationA->id, $assetCategory);
        $I->assertEquals(3, $assets['assets_count']);
        $I->assertEquals(1, $assets['client_assets_count']);
        $I->assertEquals(2, $findStatus($assets, $statusX)['assets_count']);
        $I->assertEquals(1, $findStatus($assets, $statusY)['assets_count']);
        $I->assertEquals(1, $findStatus($assets, $statusY)['client_assets_count']);

        $tools = $findCategory($payload, $locationA->id, $toolCategory);
        $I->assertEquals(1, $tools['tools_count']);
        $I->assertEquals(1, $findStatus($tools, $statusX)['tools_count']);

        $signatures = $findCategory($payload, $locationA->id, $signatureCategory);
        $I->assertEquals(1, $signatures['digital_signatures_count']);
        $I->assertEquals(1, $findStatus($signatures, $statusY)['digital_signatures_count']);

        $accessories = $findCategory($payload, $locationA->id, $accessoryCategory);
        $I->assertEquals(2, $accessories['accessories_count']);
        $I->assertEquals(0, $findStatus($accessories, $statusX)['accessories_count']);

        $consumables = $findCategory($payload, $locationA->id, $consumableCategory);
        $I->assertEquals(1, $consumables['consumables_count']);

        $assetsB = $findCategory($payload, $locationB->id, $assetCategory);
        $I->assertEquals(1, $assetsB['assets_count']);
        $I->assertEquals(1, $findStatus($assetsB, $statusY)['assets_count']);

        $assetsTotal = $findCategory($payload, 99999, $assetCategory);
        $I->assertEquals(4, $assetsTotal['assets_count']);
        $I->assertEquals(1, $assetsTotal['client_assets_count']);
        $I->assertEquals(2, $findStatus($assetsTotal, $statusY)['assets_count']);

        $I->sendGET('dashboard');
        $I->seeResponseCodeIs(200);
        $payload = json_decode($I->grabResponse(), true)['payload'];

        $assets = $findCategory($payload, $locationA->id, $assetCategory);
        $I->assertEquals(4, $assets['assets_count']);
        $I->assertEquals(3, $findStatus($assets, $statusX)['assets_count']);

        $this->user->permissions = json_encode(['branchadmin' => true]);
        $this->user->manager_location = json_encode([$locationA->id]);
        $this->user->save();
        $I->sendGET('dashboard');
        $I->seeResponseCodeIs(200);
        $payload = json_decode($I->grabResponse(), true)['payload'];

        $I->assertEquals([$locationA->id, 99999], collect($payload)->pluck('id')->all());
        $I->assertEquals(4, $findCategory($payload, 99999, $assetCategory)['assets_count']);
    }

    public function dashboardReportAssetByType(ApiTester $I)
    {
        $I->wantTo("view report asset by type");

        //load success
        $I->sendGET('dashboard/reportAsset', [
            'from' => '2023-08-01',
            'to' => '2023-08-10',
        ]);
        $I->seeResponseIsJson();
        $I->seeResponseCodeIs(200);

        //load fail
        $this->user->permissions = json_encode(['assets.view' => true]);
        $this->user->manager_location = json_encode([Location::factory()->create()->id]);
        $this->user->save();
        $I->sendGET('dashboard/reportAsset');
        $response = json_decode($I->grabResponse());
        $I->seeResponseCodeIs(401);
        $I->assertEquals(trans('admin/dashboard/message.not_permission'), $response->messages);
    }
}
