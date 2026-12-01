<?php

namespace ErnestDefoe\Greeter\Tests\integration\api;

use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * Greeter beside Gatehouse 1.5+, which keeps its queue in its own table: a
 * member it is holding or declined is never welcomed, an approved one is.
 */
class GatehouseTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-messages', 'ernestdefoe-gatehouse', 'ernestdefoe-greeter');

        // Gatehouse holds every sign-up.
        $this->setting('ernestdefoe-gatehouse.enabled', '1');
        $this->setting('ernestdefoe-greeter.enabled', true);
        $this->setting('ernestdefoe-greeter.body', 'Welcome to {forum}, {username}!');

        $this->prepareDatabase([
            User::class => [$this->normalUser()],
        ]);
    }

    /** A guest signs up through the form, so Gatehouse's rules apply. */
    private function signUp(string $username): int
    {
        $response = $this->send($this->requestWithCsrfToken($this->request('POST', '/api/users', [
            'json' => ['data' => ['type' => 'users', 'attributes' => [
                'username' => $username,
                'email' => $username.'@machine.local',
                'password' => 'correct horse battery staple',
            ]]],
        ])));
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        $id = (int) json_decode((string) $response->getBody(), true)['data']['id'];
        $this->assertSame('pending', $this->database()->table('gatehouse_applicants')->where('user_id', $id)->value('status'));

        return $id;
    }

    /** They confirm their address (the Activated event). */
    private function confirm(int $id): void
    {
        $response = $this->send($this->request('PATCH', "/api/users/$id", [
            'authenticatedAs' => 1,
            'json' => ['data' => ['type' => 'users', 'id' => (string) $id, 'attributes' => ['isEmailConfirmed' => true]]],
        ]));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    private function decide(int $id, string $status): void
    {
        $response = $this->send($this->request('PATCH', "/api/gatehouse-applicants/$id", [
            'authenticatedAs' => 1,
            'json' => ['data' => ['type' => 'gatehouse-applicants', 'id' => (string) $id, 'attributes' => ['status' => $status]]],
        ]));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    /** @return string[] the welcome messages the user has received */
    private function welcomes(int $user): array
    {
        return $this->database()->table('dialog_messages')
            ->join('dialog_user', 'dialog_user.dialog_id', '=', 'dialog_messages.dialog_id')
            ->where('dialog_user.user_id', $user)
            ->where('dialog_messages.user_id', '!=', $user)
            ->pluck('dialog_messages.content')
            ->all();
    }

    #[Test]
    public function a_member_gatehouse_is_holding_is_not_welcomed_when_they_confirm()
    {
        $id = $this->signUp('waiting');
        $this->confirm($id);

        $this->assertSame([], $this->welcomes($id));
        $this->assertNull($this->database()->table('users')->where('id', $id)->value('greeter_welcomed_at'));
    }

    #[Test]
    public function a_member_gatehouse_declined_is_not_welcomed_when_they_confirm()
    {
        $id = $this->signUp('refused');
        $this->decide($id, 'declined');
        $this->confirm($id);

        $this->assertSame([], $this->welcomes($id));
        $this->assertNull($this->database()->table('users')->where('id', $id)->value('greeter_welcomed_at'));
    }

    #[Test]
    public function a_confirmed_member_is_welcomed_once_when_gatehouse_approves_them()
    {
        $id = $this->signUp('approved');
        $this->confirm($id);
        $this->assertSame([], $this->welcomes($id), 'Not while they wait');

        $this->decide($id, 'approved');

        $welcomes = $this->welcomes($id);
        $this->assertCount(1, $welcomes);
        $this->assertStringContainsString('approved', $welcomes[0]);
    }

    #[Test]
    public function an_approved_member_is_welcomed_when_they_confirm_later()
    {
        $id = $this->signUp('later');
        $this->decide($id, 'approved');
        $this->assertSame([], $this->welcomes($id), 'Not before the address is confirmed');

        $this->confirm($id);

        $this->assertCount(1, $this->welcomes($id));
    }
}
