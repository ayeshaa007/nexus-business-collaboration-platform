<?php

namespace Database\Seeders;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class DemoMessagingSeeder extends Seeder
{
    /**
     * Seed the demo conversations shown in the frontend mock data.
     *
     * Local-only and non-destructive: an existing thread keeps its messages.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('Demo conversations were not seeded because the environment is not local.');

            return;
        }

        $this->seedConversation('e1', 'i1', [
            ['sender' => 'first', 'at' => '2023-08-15T10:15:00Z', 'body' => "Thanks for connecting. I'd love to discuss how our AI platform can revolutionize financial analytics for SMBs."],
            ['sender' => 'second', 'at' => '2023-08-15T10:30:00Z', 'body' => "I'm interested in learning more about your tech stack and ML models. Are you available for a call this week?"],
            ['sender' => 'first', 'at' => '2023-08-15T10:45:00Z', 'body' => 'Absolutely! I can walk you through our technology and current traction. How does Thursday at 2pm PT work?'],
            ['sender' => 'second', 'at' => '2023-08-15T11:00:00Z', 'body' => "Thursday works great. I'll send a calendar invite. Looking forward to it!"],
        ]);

        $this->seedConversation('e3', 'i2', [
            ['sender' => 'second', 'at' => '2023-08-16T09:00:00Z', 'body' => "I saw your pitch for HealthPulse and I'm intrigued by your approach to mental healthcare accessibility."],
            ['sender' => 'first', 'at' => '2023-08-16T09:15:00Z', 'body' => 'Thank you, Jennifer! Mental health services need to be more accessible, especially in underserved communities.'],
            ['sender' => 'second', 'at' => '2023-08-16T09:30:00Z', 'body' => 'I completely agree. Could you share more about your user acquisition strategy and current metrics?'],
        ]);

        $this->seedConversation('e2', 'i3', [
            ['sender' => 'first', 'at' => '2023-08-17T14:00:00Z', 'body' => 'Hello Robert, I noticed you invest in healthcare. While GreenLife is focused on sustainable packaging, we have some applications in medical supplies.'],
            ['sender' => 'second', 'at' => '2023-08-17T15:30:00Z', 'body' => "Interesting crossover, David. I'd be interested in learning more about your biodegradable materials and how they could be used in healthcare."],
            ['sender' => 'first', 'at' => '2023-08-17T16:45:00Z', 'body' => "Great! We've been developing materials that can safely package medical devices while being eco-friendly. Our tests show 40% less environmental impact."],
        ]);
    }

    /**
     * @param  array<int, array{sender: string, at: string, body: string}>  $messages
     */
    private function seedConversation(string $firstPublicId, string $secondPublicId, array $messages): void
    {
        $first = User::query()->where('public_id', $firstPublicId)->first();
        $second = User::query()->where('public_id', $secondPublicId)->first();

        if ($first === null || $second === null || $messages === []) {
            return;
        }

        $directKey = Conversation::directKeyFor($first->id, $second->id);
        $conversation = Conversation::query()->where('direct_key', $directKey)->first();

        if ($conversation !== null && $conversation->messages()->exists()) {
            return;
        }

        $lastDefinition = $messages[count($messages) - 1];
        $lastAt = Carbon::parse($lastDefinition['at']);

        if ($conversation === null) {
            $conversation = new Conversation([
                'type' => 'direct',
                'direct_key' => $directKey,
            ]);
            $conversation->public_id = (string) Str::ulid();
            $conversation->timestamps = false;
            $conversation->created_at = Carbon::parse($messages[0]['at']);
            $conversation->updated_at = $lastAt;
            $conversation->last_message_at = $lastAt;
            $conversation->save();

            $conversation->participants()->createMany([
                ['user_id' => $first->id],
                ['user_id' => $second->id],
            ]);
        }

        foreach ($messages as $definition) {
            $sender = $definition['sender'] === 'first' ? $first : $second;

            $message = new Message([
                'conversation_id' => $conversation->id,
                'sender_id' => $sender->id,
                'body' => $definition['body'],
            ]);
            $message->public_id = (string) Str::ulid();
            $message->timestamps = false;
            $message->created_at = Carbon::parse($definition['at']);
            $message->updated_at = Carbon::parse($definition['at']);
            $message->save();
        }

        // Covers an existing but still-empty thread (for example one opened from the UI).
        if ($conversation->last_message_at === null) {
            $conversation->forceFill(['last_message_at' => $lastAt])->save();
        }

        // The recipient of the final message has not read it yet; everyone else is caught up.
        $lastSender = $lastDefinition['sender'] === 'first' ? $first : $second;
        $previousAt = count($messages) > 1
            ? Carbon::parse($messages[count($messages) - 2]['at'])
            : null;
        $recipientId = $lastSender->is($first) ? $second->id : $first->id;

        $conversation->participants()->where('user_id', $lastSender->id)->update(['last_read_at' => $lastAt]);
        $conversation->participants()->where('user_id', $recipientId)->update(['last_read_at' => $previousAt]);
    }
}
