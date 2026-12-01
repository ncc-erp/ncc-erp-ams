<?php

use App\Exceptions\CheckoutNotAllowed;
use App\Helpers\Helper;
use App\Models\Asset;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookLog;
use Faker\Factory;
use Illuminate\Support\Facades\Auth;

class ApiCheckoutAssetsCest
{
    protected $faker;
    protected $user;
    protected $timeFormat;

    public function _before(ApiTester $I)
    {
        $this->faker = Factory::create();
        $this->user = User::factory()->create();
        $I->amBearerAuthenticated($I->getToken($this->user));
        $this->user->permissions = json_encode(["admin" => "1"]);
        $this->user->save();
    }

    /** @test */
    public function checkoutAssetToUser(ApiTester $I)
    {
        $I->wantTo('Check out an asset to a user');
        //Grab an asset from the database that isn't checked out.
        $asset = Asset::factory()->laptopAir()->create([
            'rtd_location_id' => Location::factory()->create()->id,
            'supplier_id' => Supplier::factory()->create()->id,
            'user_id' => $this->user->id,
            'assigned_status' => 0,
            'status_id' => 5,
        ]);
        $asset->save();
        $targetUser = User::factory()->create();
        $data = [
            'assigned_user' => $targetUser->id,
            'note' => $this->faker->paragraph(),
            'expected_checkin' => '2018-05-24',
            'name' => $this->faker->name(),
            'checkout_to_type' => 'user',
        ];
        $response = $I->sendPOST("/hardware/{$asset->id}/checkout", $data);
        $I->seeResponseIsJson();
        $I->seeResponseCodeIs(200);

        $response = json_decode($I->grabResponse());
        
        $I->assertEquals('success', $response->status);
        $I->assertEquals(trans('admin/hardware/message.checkout.success'), $response->messages);

        // Confirm results.
        $I->sendGET("/hardware/{$asset->id}");
        $I->seeResponseContainsJson([
            'assigned_to' => [
                'id' => $targetUser->id,
                'type' => 'user',
            ],
            'name' => ($asset->name) ? $asset->name : '',
            'expected_checkin' => Helper::getFormattedDateObject('2018-05-24', 'date'),
        ]);
    }

    /** @test */
    public function checkinAsset(ApiTester $I)
    {
        $I->wantTo('Checkin an asset that is currently checked out');
        $userTarget = User::factory()->create();
        $asset = Asset::factory()->laptopAir()->create([
            'rtd_location_id' => Location::factory()->create()->id,
            'supplier_id' => Supplier::factory()->create()->id,
            'user_id' => $this->user->id,
            'assigned_to' => $userTarget->id,
            'assigned_type'=> 'App\Models\User',
        ]);

        $I->sendPOST("/hardware/{$asset->id}/checkin", [
            'note' => 'Checkin Note',
        ]);
        $I->seeResponseIsJson();
        $I->seeResponseCodeIs(200);

        $response = json_decode($I->grabResponse());
        $I->assertEquals('success', $response->status);
        $I->assertEquals(trans('admin/hardware/message.checkin.success'), $response->messages);

        //Confirm checkin
        $I->sendPATCH("/hardware/{$asset->id}", [
            'assigned_status' => 2,
            'send_accept' => $asset->id,
        ]);

        // Verify
        $I->sendGET("/hardware/{$asset->id}");
        $I->seeResponseContainsJson([
            'assigned_to' => null,
        ]);
    }

    /** @test */
    public function checkoutAssetWhenWebhookIsUnreachable(ApiTester $I)
    {
        $I->wantTo('Check out an asset when the webhook cannot be reached');
        $webhook = Webhook::factory()->create([
            'url' => 'http://127.0.0.1:1/hook',
            'type' => ['CHECKOUT_ASSET'],
        ]);
        $asset = Asset::factory()->laptopAir()->create([
            'rtd_location_id' => Location::factory()->create()->id,
            'supplier_id' => Supplier::factory()->create()->id,
            'user_id' => $this->user->id,
            'assigned_status' => config('enum.assigned_status.DEFAULT'),
            'status_id' => config('enum.status_id.READY_TO_DEPLOY'),
        ]);
        $targetUser = User::factory()->create();

        $I->sendPOST("/hardware/{$asset->id}/checkout", [
            'assigned_user' => $targetUser->id,
            'checkout_to_type' => 'user',
        ]);
        $I->seeResponseCodeIs(200);
        $response = json_decode($I->grabResponse());
        $I->assertEquals('success', $response->status);

        $asset->refresh();
        $I->assertEquals($targetUser->id, $asset->assigned_to);
        $I->assertEquals(config('enum.assigned_status.WAITINGCHECKOUT'), $asset->assigned_status);

        $log = WebhookLog::where('webhook_id', $webhook->id)->first();
        $I->assertNotNull($log);
        $I->assertEquals('CHECKOUT_ASSET', $log->type);
        $I->assertEquals(500, $log->status_code);
    }

    /** @test */
    public function confirmCheckoutWhenWebhookIsUnreachable(ApiTester $I)
    {
        $I->wantTo('Confirm an asset checkout when the webhook cannot be reached');
        $webhook = Webhook::factory()->create([
            'url' => 'http://127.0.0.1:1/hook',
            'type' => ['CONFIRM_CHECKOUT'],
        ]);
        $targetUser = User::factory()->create();
        $asset = Asset::factory()->laptopAir()->create([
            'rtd_location_id' => Location::factory()->create()->id,
            'supplier_id' => Supplier::factory()->create()->id,
            'user_id' => $this->user->id,
            'assigned_status' => config('enum.assigned_status.WAITINGCHECKOUT'),
            'status_id' => config('enum.status_id.ASSIGN'),
            'assigned_to' => $targetUser->id,
            'assigned_type' => User::class,
            'checkout_counter' => 0,
        ]);

        $I->sendPost("/hardware/{$asset->id}?_method=PUT", [
            'assigned_status' => config('enum.assigned_status.ACCEPT'),
        ]);
        $I->seeResponseCodeIs(200);
        $response = json_decode($I->grabResponse());
        $I->assertEquals('success', $response->status);

        $asset->refresh();
        $I->assertEquals(config('enum.assigned_status.ACCEPT'), $asset->assigned_status);
        $I->assertEquals(1, $asset->checkout_counter);

        $log = WebhookLog::where('webhook_id', $webhook->id)->first();
        $I->assertNotNull($log);
        $I->assertEquals('CONFIRM_CHECKOUT', $log->type);
        $I->assertEquals(500, $log->status_code);
    }
}
