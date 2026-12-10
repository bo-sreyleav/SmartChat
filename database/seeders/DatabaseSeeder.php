<?php

namespace Database\Seeders;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Demo accounts for testing. Every password is: password
     */
    public function run(): void
    {
        $people = [
            ['name' => 'Sophea Chan', 'username' => 'sophea', 'email' => 'sophea@smartchat.test', 'bio' => 'Design student. Coffee first.'],
            ['name' => 'Dara Kim', 'username' => 'dara', 'email' => 'dara@smartchat.test', 'bio' => 'Backend enthusiast.'],
            ['name' => 'Maly Sok', 'username' => 'maly', 'email' => 'maly@smartchat.test', 'bio' => 'Always up for a call.'],
            ['name' => 'Visal Heng', 'username' => 'visal', 'email' => 'visal@smartchat.test', 'bio' => null],
        ];

        $users = collect($people)->map(fn ($p) => User::updateOrCreate(
            ['email' => $p['email']],
            $p + ['password' => Hash::make('password'), 'email_verified_at' => now()],
        ));

        [$sophea, $dara, $maly] = [$users[0], $users[1], $users[2]];

        $chat = Conversation::between($sophea, $dara);
        if ($chat->messages()->doesntExist()) {
            $lines = [
                [$sophea, 'Hi Dara! Did you finish the database part of the project?'],
                [$dara, 'Almost — migrations are done, I am writing the seeders now.'],
                [$sophea, 'Nice. I will send you the UI mockups tonight 🎨'],
                [$dara, 'Perfect, thanks! Here is the Laravel docs page I used: https://laravel.com/docs/migrations'],
            ];
            foreach ($lines as $i => [$sender, $text]) {
                $message = $chat->messages()->create(['user_id' => $sender->id, 'type' => 'text', 'body' => $text]);
                $message->forceFill(['created_at' => now()->subMinutes(30 - $i * 5), 'updated_at' => now()->subMinutes(30 - $i * 5)])->save();
            }
            $chat->update(['last_message_at' => now()->subMinutes(15)]);
        }

        $chat2 = Conversation::between($sophea, $maly);
        if ($chat2->messages()->doesntExist()) {
            $chat2->messages()->create(['user_id' => $maly->id, 'type' => 'text', 'body' => 'Call me when you are free to test video calls 📞']);
            $chat2->update(['last_message_at' => now()]);
        }
    }
}
