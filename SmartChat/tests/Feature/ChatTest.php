<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'null']); // no WebSocket server needed for tests
        Storage::fake('local');
    }

    public function test_user_can_start_a_chat_and_send_a_message(): void
    {
        [$a, $b] = User::factory()->count(2)->create();

        $conversationId = $this->actingAs($a)
            ->postJson('/ajax/conversations', ['user_id' => $b->id])
            ->assertOk()
            ->json('conversation.id');

        $this->postJson("/ajax/conversations/{$conversationId}/messages", ['body' => 'Hello Laravel'])
            ->assertCreated()
            ->assertJsonPath('message.body', 'Hello Laravel');

        $this->assertDatabaseHas('messages', ['conversation_id' => $conversationId, 'body' => 'Hello Laravel']);

        $this->actingAs($b)->getJson("/ajax/conversations/{$conversationId}/messages")
            ->assertOk()
            ->assertJsonCount(1, 'messages');
    }

    public function test_outsiders_cannot_read_a_conversation(): void
    {
        [$a, $b, $stranger] = User::factory()->count(3)->create();
        $conversation = Conversation::between($a, $b);

        $this->actingAs($stranger)->getJson("/ajax/conversations/{$conversation->id}/messages")->assertForbidden();
        $this->actingAs($stranger)->get("/chat/{$conversation->id}")->assertForbidden();
    }

    public function test_only_the_sender_can_edit_or_delete_for_everyone(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $conversation = Conversation::between($a, $b);
        $message = $conversation->messages()->create(['user_id' => $a->id, 'type' => 'text', 'body' => 'original']);

        $this->actingAs($b)->patchJson("/ajax/messages/{$message->id}", ['body' => 'hacked'])->assertForbidden();
        $this->actingAs($b)->deleteJson("/ajax/messages/{$message->id}?scope=everyone")->assertForbidden();

        $this->actingAs($a)->patchJson("/ajax/messages/{$message->id}", ['body' => 'edited'])
            ->assertOk()->assertJsonPath('message.is_edited', true);
        $this->actingAs($a)->deleteJson("/ajax/messages/{$message->id}?scope=everyone")
            ->assertOk()->assertJsonPath('message.is_deleted', true);
    }

    public function test_delete_for_me_hides_message_only_for_that_user(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $conversation = Conversation::between($a, $b);
        $message = $conversation->messages()->create(['user_id' => $a->id, 'type' => 'text', 'body' => 'secret']);

        $this->actingAs($b)->deleteJson("/ajax/messages/{$message->id}?scope=me")->assertOk();

        $this->actingAs($b)->getJson("/ajax/conversations/{$conversation->id}/messages")->assertJsonCount(0, 'messages');
        $this->actingAs($a)->getJson("/ajax/conversations/{$conversation->id}/messages")->assertJsonCount(1, 'messages');
    }

    public function test_reactions_can_be_added_changed_and_removed(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $conversation = Conversation::between($a, $b);
        $message = $conversation->messages()->create(['user_id' => $a->id, 'type' => 'text', 'body' => 'hi']);

        $this->actingAs($b)->postJson("/ajax/messages/{$message->id}/reactions", ['emoji' => '👍'])
            ->assertJsonPath('message.reactions.0.emoji', '👍');
        $this->postJson("/ajax/messages/{$message->id}/reactions", ['emoji' => '❤️'])
            ->assertJsonPath('message.reactions.0.emoji', '❤️');
        $this->postJson("/ajax/messages/{$message->id}/reactions", ['emoji' => '❤️'])
            ->assertJsonCount(0, 'message.reactions');
        $this->postJson("/ajax/messages/{$message->id}/reactions", ['emoji' => 'not an emoji'])
            ->assertUnprocessable();
    }

    public function test_files_and_voice_messages_are_stored_privately(): void
    {
        [$a, $b, $stranger] = User::factory()->count(3)->create();
        $conversation = Conversation::between($a, $b);

        $response = $this->actingAs($a)->post("/ajax/conversations/{$conversation->id}/messages", [
            'files' => [UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $attachmentId = $response->json('message.attachments.0.id');
        $this->actingAs($b)->get("/attachments/{$attachmentId}")->assertOk();
        $this->actingAs($stranger)->get("/attachments/{$attachmentId}")->assertForbidden();

        $this->actingAs($a)->post("/ajax/conversations/{$conversation->id}/messages", [
            'files' => [UploadedFile::fake()->create('virus.exe', 10)],
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_marking_messages_read(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $conversation = Conversation::between($a, $b);
        $conversation->messages()->create(['user_id' => $a->id, 'type' => 'text', 'body' => 'one']);

        $this->assertSame(1, $conversation->unreadCountFor($b));
        $this->actingAs($b)->postJson("/ajax/conversations/{$conversation->id}/read")->assertJsonPath('read', 1);
        $this->assertSame(0, $conversation->unreadCountFor($b));
    }
}
