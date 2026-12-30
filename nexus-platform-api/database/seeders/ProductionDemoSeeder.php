<?php

namespace Database\Seeders;

use App\Enums\CollaborationRequestStatus;
use App\Enums\DealCurrency;
use App\Enums\DealStatus;
use App\Enums\DocumentActivityAction;
use App\Enums\DocumentCategory;
use App\Enums\DocumentSharePermission;
use App\Enums\MeetingInvitationStatus;
use App\Enums\MeetingType;
use App\Enums\UserRole;
use App\Enums\WalletCurrency;
use App\Models\CollaborationRequest;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\Meeting;
use App\Models\Message;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CollaborationNotificationService;
use App\Services\DealDocumentService;
use App\Services\DealService;
use App\Services\DocumentActivityService;
use App\Services\EscrowService;
use App\Services\MeetingService;
use App\Services\WalletService;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ProductionDemoSeeder extends Seeder
{
    public const DEMO_EMAIL_DOMAIN = 'demo.nexus.example';

    /**
     * Seed clearly labelled, idempotent demonstration data into an existing
     * database without modifying any pre-existing users or records.
     *
     * This seeder is deliberately NOT called from DatabaseSeeder. Invoke it
     * explicitly when demo data is wanted:
     *
     *     php artisan db:seed --class=ProductionDemoSeeder --force
     */
    public function run(): void
    {
        $anchor = Carbon::now('UTC')->toImmutable();

        $stats = [
            'users' => 0,
            'profiles' => 0,
            'collaboration_requests' => 0,
            'wallet_transactions' => 0,
            'documents' => 0,
            'document_shares' => 0,
            'deals' => 0,
            'escrows' => 0,
            'conversations' => 0,
            'messages' => 0,
            'meetings' => 0,
        ];

        $walletService = app(WalletService::class);
        $collaborationNotifications = app(CollaborationNotificationService::class);
        $documentActivity = app(DocumentActivityService::class);
        $dealService = app(DealService::class);
        $dealDocumentService = app(DealDocumentService::class);
        $escrowService = app(EscrowService::class);
        $meetingService = app(MeetingService::class);

        DB::transaction(function () use (
            $anchor,
            &$stats,
            $walletService,
            $collaborationNotifications,
            $documentActivity,
            $dealService,
            $dealDocumentService,
            $escrowService,
            $meetingService,
        ): void {
            $users = $this->seedUsers($anchor, $stats);

            $this->seedCollaborationRequests(
                $anchor,
                $users,
                $collaborationNotifications,
                $stats,
            );

            $this->seedWallets($anchor, $users, $walletService, $stats);

            $documents = $this->seedDocuments($anchor, $users, $documentActivity, $stats);

            $deals = $this->seedDeals(
                $anchor,
                $users,
                $documents,
                $dealService,
                $dealDocumentService,
                $escrowService,
                $stats,
            );

            $this->seedConversations($anchor, $users, $stats);

            $this->seedMeetings($anchor, $users, $deals, $meetingService, $stats);
        });

        $this->command?->info(
            'ProductionDemoSeeder completed. Created: '
            .collect($stats)->map(fn (int $count, string $name): string => "{$name}={$count}")->implode(', ')
            .'. Existing records were left untouched.'
        );
    }

    /**
     * @param  array<string, int>  $stats
     * @return array<string, User>
     */
    private function seedUsers(CarbonInterface $anchor, array &$stats): array
    {
        $specs = [
            [
                'key' => 'ent1',
                'public_id' => 'demo-ent-0001',
                'name' => 'Maya Chen',
                'email' => 'maya.chen@'.self::DEMO_EMAIL_DOMAIN,
                'role' => UserRole::Entrepreneur,
                'bio' => 'Demo profile. Fictional founder building escrow-backed payment operations for independent contractors.',
                'created_at' => $this->demoTime($anchor, 84, 9),
                'profile' => [
                    'startup_name' => 'Northstar Ledger (Demo)',
                    'pitch_summary' => 'Escrow-backed payment workflows that help small studios pay contractors and release milestones safely.',
                    'funding_needed' => '$1.2M',
                    'industry' => 'FinTech',
                    'location' => 'Austin, TX',
                    'founded_year' => 2022,
                    'team_size' => 11,
                ],
            ],
            [
                'key' => 'ent2',
                'public_id' => 'demo-ent-0002',
                'name' => 'Idris Okafor',
                'email' => 'idris.okafor@'.self::DEMO_EMAIL_DOMAIN,
                'role' => UserRole::Entrepreneur,
                'bio' => 'Demo profile. Fictional operator developing battery health analytics for commercial fleets.',
                'created_at' => $this->demoTime($anchor, 82, 11),
                'profile' => [
                    'startup_name' => 'VerdeGrid Analytics (Demo)',
                    'pitch_summary' => 'Software that predicts commercial battery degradation and schedules charging to extend fleet life.',
                    'funding_needed' => '€2.0M',
                    'industry' => 'CleanTech',
                    'location' => 'Rotterdam, Netherlands',
                    'founded_year' => 2021,
                    'team_size' => 16,
                ],
            ],
            [
                'key' => 'ent3',
                'public_id' => 'demo-ent-0003',
                'name' => 'Sofia Alvarez',
                'email' => 'sofia.alvarez@'.self::DEMO_EMAIL_DOMAIN,
                'role' => UserRole::Entrepreneur,
                'bio' => 'Demo profile. Fictional clinician-turned-founder working on coordinated remote care.',
                'created_at' => $this->demoTime($anchor, 61, 10),
                'profile' => [
                    'startup_name' => 'CareCircle (Demo)',
                    'pitch_summary' => 'A shared care plan for small clinics and families to coordinate follow-ups between appointments.',
                    'funding_needed' => '€750K',
                    'industry' => 'HealthTech',
                    'location' => 'Madrid, Spain',
                    'founded_year' => 2023,
                    'team_size' => 7,
                ],
            ],
            [
                'key' => 'ent4',
                'public_id' => 'demo-ent-0004',
                'name' => 'Kenji Watanabe',
                'email' => 'kenji.watanabe@'.self::DEMO_EMAIL_DOMAIN,
                'role' => UserRole::Entrepreneur,
                'bio' => 'Demo profile. Fictional robotics engineer building compact warehouse automation.',
                'created_at' => $this->demoTime($anchor, 69, 14),
                'profile' => [
                    'startup_name' => 'Kumo Robotics (Demo)',
                    'pitch_summary' => 'Modular picking robots for small and mid-sized warehouses, deployed without fixed conveyors.',
                    'funding_needed' => '$2.5M',
                    'industry' => 'Robotics',
                    'location' => 'Osaka, Japan',
                    'founded_year' => 2020,
                    'team_size' => 22,
                ],
            ],
            [
                'key' => 'inv1',
                'public_id' => 'demo-inv-0001',
                'name' => 'Priya Nair',
                'email' => 'priya.nair@'.self::DEMO_EMAIL_DOMAIN,
                'role' => UserRole::Investor,
                'bio' => 'Demo profile. Fictional partner at a small seed fund focused on financial operations and B2B software.',
                'created_at' => $this->demoTime($anchor, 86, 10),
                'profile' => [
                    'investment_interests' => ['FinTech', 'B2B SaaS', 'AI/ML'],
                    'investment_stage' => ['Pre-seed', 'Seed'],
                    'portfolio_companies' => ['LedgerWorks (Demo)', 'FieldNote (Demo)', 'RoutePay (Demo)'],
                    'total_investments' => 14,
                    'minimum_investment' => '$250K',
                    'maximum_investment' => '$1.5M',
                    'location' => 'London, United Kingdom',
                ],
            ],
            [
                'key' => 'inv2',
                'public_id' => 'demo-inv-0002',
                'name' => 'Tomasz Kowalski',
                'email' => 'tomasz.kowalski@'.self::DEMO_EMAIL_DOMAIN,
                'role' => UserRole::Investor,
                'bio' => 'Demo profile. Fictional climate investor backing early energy and mobility software teams.',
                'created_at' => $this->demoTime($anchor, 83, 15),
                'profile' => [
                    'investment_interests' => ['CleanTech', 'Energy', 'Mobility'],
                    'investment_stage' => ['Seed', 'Series A'],
                    'portfolio_companies' => ['GridPulse (Demo)', 'ChargePath (Demo)', 'CargoMile (Demo)'],
                    'total_investments' => 11,
                    'minimum_investment' => '€400K',
                    'maximum_investment' => '€2.5M',
                    'location' => 'Berlin, Germany',
                ],
            ],
            [
                'key' => 'inv3',
                'public_id' => 'demo-inv-0003',
                'name' => 'Grace Kim',
                'email' => 'grace.kim@'.self::DEMO_EMAIL_DOMAIN,
                'role' => UserRole::Investor,
                'bio' => 'Demo profile. Fictional angel investor supporting healthcare and automation founders in Asia-Pacific.',
                'created_at' => $this->demoTime($anchor, 78, 13),
                'profile' => [
                    'investment_interests' => ['HealthTech', 'Robotics', 'Automation'],
                    'investment_stage' => ['Pre-seed', 'Seed', 'Series A'],
                    'portfolio_companies' => ['VitalLink (Demo)', 'DockSense (Demo)', 'MediNote (Demo)'],
                    'total_investments' => 9,
                    'minimum_investment' => '$200K',
                    'maximum_investment' => '$2M',
                    'location' => 'Singapore',
                ],
            ],
        ];

        $users = [];

        foreach ($specs as $spec) {
            /** @var UserRole $role */
            $role = $spec['role'];
            /** @var CarbonInterface $createdAt */
            $createdAt = $spec['created_at'];

            $existing = User::query()->where('email', $spec['email'])->first();

            if ($existing !== null) {
                if ((string) $existing->public_id !== $spec['public_id'] || $existing->role !== $role) {
                    $this->command?->warn(
                        "Skipped demo user {$spec['email']} because an existing account uses that email with different identity details."
                    );

                    continue;
                }

                $user = $existing;
            } else {
                $user = $this->runAt($createdAt, function () use ($spec, $role, $createdAt): User {
                    $user = new User;
                    $user->forceFill([
                        'public_id' => $spec['public_id'],
                        'name' => $spec['name'],
                        'email' => $spec['email'],
                        'password' => Str::random(64),
                        'role' => $role,
                        'avatar_url' => null,
                        'bio' => $spec['bio'],
                        'email_verified_at' => $createdAt,
                    ]);
                    $user->save();

                    return $user;
                });

                $stats['users']++;
            }

            $profileRelation = $role === UserRole::Entrepreneur ? 'entrepreneurProfile' : 'investorProfile';
            $profileExists = $user->{$profileRelation}()->exists();

            if (! $profileExists) {
                $this->runAt($createdAt, function () use ($user, $profileRelation, $spec): void {
                    $user->{$profileRelation}()->create($spec['profile']);
                });
                $stats['profiles']++;
            }

            $users[$spec['key']] = $user->fresh();
        }

        return $users;
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<string, int>  $stats
     */
    private function seedCollaborationRequests(
        CarbonInterface $anchor,
        array $users,
        CollaborationNotificationService $notifications,
        array &$stats,
    ): void {
        $specs = [
            [
                'public_id' => 'demo-collab-0001',
                'sender' => 'ent1',
                'recipient' => 'inv1',
                'status' => CollaborationRequestStatus::Accepted,
                'message' => '[Demo] We just opened a small seed round and would value your perspective on our escrow workflows.',
                'created_at' => $this->demoTime($anchor, 76, 10, 15),
                'changed_at' => $this->demoTime($anchor, 75, 9, 30),
            ],
            [
                'public_id' => 'demo-collab-0002',
                'sender' => 'ent2',
                'recipient' => 'inv2',
                'status' => CollaborationRequestStatus::Accepted,
                'message' => '[Demo] Our fleet battery analytics pilot is expanding in the Benelux and we are preparing a seed round.',
                'created_at' => $this->demoTime($anchor, 68, 13, 0),
                'changed_at' => $this->demoTime($anchor, 67, 11, 20),
            ],
            [
                'public_id' => 'demo-collab-0003',
                'sender' => 'ent3',
                'recipient' => 'inv3',
                'status' => CollaborationRequestStatus::Pending,
                'message' => '[Demo] CareCircle is looking for a healthcare angel to help plan our first clinic rollout.',
                'created_at' => $this->demoTime($anchor, 4, 15, 40),
                'changed_at' => null,
            ],
            [
                'public_id' => 'demo-collab-0004',
                'sender' => 'ent4',
                'recipient' => 'inv1',
                'status' => CollaborationRequestStatus::Pending,
                'message' => '[Demo] Would you be open to an introduction before our warehouse pilot milestone review?',
                'created_at' => $this->demoTime($anchor, 2, 11, 5),
                'changed_at' => null,
            ],
            [
                'public_id' => 'demo-collab-0005',
                'sender' => 'inv2',
                'recipient' => 'ent4',
                'status' => CollaborationRequestStatus::Accepted,
                'message' => '[Demo] I saw the Kumo Robotics pilot summary and would like to compare notes on European distribution.',
                'created_at' => $this->demoTime($anchor, 52, 10, 0),
                'changed_at' => $this->demoTime($anchor, 51, 16, 10),
            ],
            [
                'public_id' => 'demo-collab-0006',
                'sender' => 'inv3',
                'recipient' => 'ent1',
                'status' => CollaborationRequestStatus::Declined,
                'message' => '[Demo] I am exploring payment infrastructure investments and would like to learn more about Northstar.',
                'created_at' => $this->demoTime($anchor, 47, 9, 0),
                'changed_at' => $this->demoTime($anchor, 46, 14, 45),
            ],
            [
                'public_id' => 'demo-collab-0007',
                'sender' => 'ent2',
                'recipient' => 'inv3',
                'status' => CollaborationRequestStatus::Cancelled,
                'message' => '[Demo] Sharing an early look at our fleet analytics pilot before we focus on European investors.',
                'created_at' => $this->demoTime($anchor, 39, 12, 0),
                'changed_at' => $this->demoTime($anchor, 38, 8, 30),
            ],
            [
                'public_id' => 'demo-collab-0008',
                'sender' => 'ent3',
                'recipient' => 'inv2',
                'status' => CollaborationRequestStatus::Pending,
                'message' => '[Demo] Could we compare notes on impact reporting for clinic partnerships?',
                'created_at' => $this->demoTime($anchor, 1, 9, 25),
                'changed_at' => null,
            ],
        ];

        foreach ($specs as $spec) {
            $sender = $users[$spec['sender']] ?? null;
            $recipient = $users[$spec['recipient']] ?? null;

            if ($sender === null || $recipient === null) {
                continue;
            }

            if (CollaborationRequest::query()->where('public_id', $spec['public_id'])->exists()) {
                continue;
            }

            $pendingKey = CollaborationRequest::pendingKeyFor($sender->id, $recipient->id);
            /** @var CarbonInterface $createdAt */
            $createdAt = $spec['created_at'];

            $request = $this->runAt($createdAt, function () use ($spec, $sender, $recipient, $pendingKey, $notifications): CollaborationRequest {
                $request = new CollaborationRequest;
                $request->forceFill([
                    'public_id' => $spec['public_id'],
                    'sender_id' => $sender->id,
                    'recipient_id' => $recipient->id,
                    'message' => $spec['message'],
                    'status' => CollaborationRequestStatus::Pending,
                    'active_pending_key' => $pendingKey,
                ]);
                $request->save();

                $notifications->requestReceived($request);

                return $request;
            });

            $stats['collaboration_requests']++;

            /** @var CollaborationRequestStatus $finalStatus */
            $finalStatus = $spec['status'];

            if ($finalStatus === CollaborationRequestStatus::Pending) {
                continue;
            }

            /** @var CarbonInterface $changedAt */
            $changedAt = $spec['changed_at'];

            $actor = $finalStatus === CollaborationRequestStatus::Cancelled ? $sender : $recipient;

            $this->runAt($changedAt, function () use ($request, $finalStatus, $changedAt, $notifications, $actor): void {
                $attributes = [
                    'status' => $finalStatus,
                    'active_pending_key' => null,
                ];

                if ($finalStatus === CollaborationRequestStatus::Cancelled) {
                    $attributes['cancelled_at'] = $changedAt;
                } else {
                    $attributes['responded_at'] = $changedAt;
                }

                $request->forceFill($attributes)->save();
                $notifications->statusChanged($request->refresh(), $actor);
            });
        }
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<string, int>  $stats
     */
    private function seedWallets(
        CarbonInterface $anchor,
        array $users,
        WalletService $wallets,
        array &$stats,
    ): void {
        $deposits = [
            [
                'user' => 'inv1',
                'currency' => WalletCurrency::USD,
                'amount_minor' => 300_000_000,
                'idempotency_key' => 'demo-wallet-deposit-inv1-usd',
                'note' => '[Demo] Simulated funding for demonstration escrows',
                'at' => $this->demoTime($anchor, 91, 10),
            ],
            [
                'user' => 'inv2',
                'currency' => WalletCurrency::EUR,
                'amount_minor' => 150_000_000,
                'idempotency_key' => 'demo-wallet-deposit-inv2-eur',
                'note' => '[Demo] Simulated funding for demonstration escrows',
                'at' => $this->demoTime($anchor, 90, 11),
            ],
            [
                'user' => 'inv3',
                'currency' => WalletCurrency::GBP,
                'amount_minor' => 100_000_000,
                'idempotency_key' => 'demo-wallet-deposit-inv3-gbp',
                'note' => '[Demo] Simulated funding for demonstration escrows',
                'at' => $this->demoTime($anchor, 89, 12),
            ],
        ];

        foreach ($deposits as $deposit) {
            $user = $users[$deposit['user']] ?? null;

            if ($user === null) {
                continue;
            }

            $alreadyExists = WalletTransaction::query()
                ->where('idempotency_key', $deposit['idempotency_key'])
                ->exists();

            /** @var CarbonInterface $at */
            $at = $deposit['at'];

            $this->runAt($at, function () use ($wallets, $user, $deposit): void {
                $wallets->deposit(
                    $user,
                    $deposit['currency'],
                    $deposit['amount_minor'],
                    $deposit['idempotency_key'],
                    $deposit['note'],
                );
            });

            if (! $alreadyExists) {
                $stats['wallet_transactions']++;
            }
        }
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<string, int>  $stats
     * @return array<string, Document>
     */
    private function seedDocuments(
        CarbonInterface $anchor,
        array $users,
        DocumentActivityService $activity,
        array &$stats,
    ): array {
        $specs = [
            'doc1' => [
                'public_id' => 'demo-doc-0001',
                'owner' => 'ent1',
                'original_name' => 'Northstar_Ledger_Seed_Deck.pdf',
                'extension' => 'pdf',
                'mime_type' => 'application/pdf',
                'category' => DocumentCategory::PitchDeck,
                'description' => '[Demo] Placeholder seed deck for the fictional Northstar Ledger startup.',
                'content' => $this->placeholderPdf('Northstar Ledger (Demo) Seed Deck'),
                'created_at' => $this->demoTime($anchor, 66, 11),
                'share' => [
                    'with' => 'inv1',
                    'permission' => DocumentSharePermission::Download,
                    'at' => $this->demoTime($anchor, 65, 9),
                    'viewed_at' => $this->demoTime($anchor, 64, 14),
                ],
            ],
            'doc2' => [
                'public_id' => 'demo-doc-0002',
                'owner' => 'ent2',
                'original_name' => 'VerdeGrid_Operating_Model.csv',
                'extension' => 'csv',
                'mime_type' => 'text/csv',
                'category' => DocumentCategory::Financial,
                'description' => '[Demo] Placeholder operating model extract for fictional VerdeGrid Analytics.',
                'content' => "Metric,Value\nDemo note,Placeholder only\nPilot fleets,12\n",
                'created_at' => $this->demoTime($anchor, 45, 15),
                'share' => [
                    'with' => 'inv2',
                    'permission' => DocumentSharePermission::Download,
                    'at' => $this->demoTime($anchor, 44, 10),
                    'viewed_at' => $this->demoTime($anchor, 43, 16),
                ],
            ],
            'doc3' => [
                'public_id' => 'demo-doc-0003',
                'owner' => 'ent3',
                'original_name' => 'CareCircle_Pilot_Report.pdf',
                'extension' => 'pdf',
                'mime_type' => 'application/pdf',
                'category' => DocumentCategory::MarketResearch,
                'description' => '[Demo] Placeholder clinic pilot summary for fictional CareCircle.',
                'content' => $this->placeholderPdf('CareCircle (Demo) Pilot Report'),
                'created_at' => $this->demoTime($anchor, 36, 9),
                'share' => [
                    'with' => 'inv3',
                    'permission' => DocumentSharePermission::Download,
                    'at' => $this->demoTime($anchor, 35, 13),
                    'viewed_at' => $this->demoTime($anchor, 34, 11),
                ],
            ],
            'doc4' => [
                'public_id' => 'demo-doc-0004',
                'owner' => 'ent4',
                'original_name' => 'Kumo_Robotics_Unit_Economics.csv',
                'extension' => 'csv',
                'mime_type' => 'text/csv',
                'category' => DocumentCategory::Financial,
                'description' => '[Demo] Placeholder unit economics for fictional Kumo Robotics.',
                'content' => "Metric,Value\nDemo note,Placeholder only\nPilot sites,3\n",
                'created_at' => $this->demoTime($anchor, 42, 14),
                'share' => [
                    'with' => 'inv1',
                    'permission' => DocumentSharePermission::View,
                    'at' => $this->demoTime($anchor, 41, 10),
                    'viewed_at' => $this->demoTime($anchor, 40, 17),
                ],
            ],
            'doc5' => [
                'public_id' => 'demo-doc-0005',
                'owner' => 'ent1',
                'original_name' => 'Northstar_Ledger_Cap_Table.pdf',
                'extension' => 'pdf',
                'mime_type' => 'application/pdf',
                'category' => DocumentCategory::Legal,
                'description' => '[Demo] Placeholder cap table for the fictional Northstar Ledger startup.',
                'content' => $this->placeholderPdf('Northstar Ledger (Demo) Cap Table'),
                'created_at' => $this->demoTime($anchor, 52, 10),
                'share' => [
                    'with' => 'inv1',
                    'permission' => DocumentSharePermission::Download,
                    'at' => $this->demoTime($anchor, 51, 12),
                    'viewed_at' => $this->demoTime($anchor, 50, 15),
                ],
            ],
            'doc6' => [
                'public_id' => 'demo-doc-0006',
                'owner' => 'ent2',
                'original_name' => 'VerdeGrid_Term_Sheet_Summary.pdf',
                'extension' => 'pdf',
                'mime_type' => 'application/pdf',
                'category' => DocumentCategory::Legal,
                'description' => '[Demo] Placeholder term sheet summary for fictional VerdeGrid Analytics.',
                'content' => $this->placeholderPdf('VerdeGrid Analytics (Demo) Term Sheet Summary'),
                'created_at' => $this->demoTime($anchor, 37, 11),
                'share' => [
                    'with' => 'inv2',
                    'permission' => DocumentSharePermission::View,
                    'at' => $this->demoTime($anchor, 36, 14),
                    'viewed_at' => $this->demoTime($anchor, 35, 9),
                ],
            ],
            'doc7' => [
                'public_id' => 'demo-doc-0007',
                'owner' => 'ent4',
                'original_name' => 'Kumo_Robotics_Pilot_Agreement.pdf',
                'extension' => 'pdf',
                'mime_type' => 'application/pdf',
                'category' => DocumentCategory::Legal,
                'description' => '[Demo] Placeholder pilot agreement for fictional Kumo Robotics.',
                'content' => $this->placeholderPdf('Kumo Robotics (Demo) Pilot Agreement'),
                'created_at' => $this->demoTime($anchor, 44, 10),
                'share' => [
                    'with' => 'inv3',
                    'permission' => DocumentSharePermission::Download,
                    'at' => $this->demoTime($anchor, 43, 11),
                    'viewed_at' => $this->demoTime($anchor, 42, 15),
                ],
            ],
        ];

        $documents = [];

        foreach ($specs as $key => $spec) {
            $owner = $users[$spec['owner']] ?? null;

            if ($owner === null) {
                continue;
            }

            $storedPath = 'documents/'.$owner->public_id.'/'.$spec['public_id'].'.'.$spec['extension'];
            $stored = Storage::disk('local')->put($storedPath, $spec['content']);

            if ($stored === false) {
                throw new RuntimeException("Unable to write demo document {$storedPath}.");
            }

            $document = Document::query()->where('public_id', $spec['public_id'])->first();

            if ($document === null) {
                /** @var CarbonInterface $createdAt */
                $createdAt = $spec['created_at'];

                $document = $this->runAt($createdAt, function () use ($spec, $owner, $storedPath, $activity): Document {
                    $document = new Document;
                    $document->forceFill([
                        'public_id' => $spec['public_id'],
                        'owner_id' => $owner->id,
                        'original_name' => $spec['original_name'],
                        'stored_path' => $storedPath,
                        'mime_type' => $spec['mime_type'],
                        'extension' => $spec['extension'],
                        'size' => strlen($spec['content']),
                        'category' => $spec['category'],
                        'description' => $spec['description'],
                        'disk' => 'local',
                    ]);
                    $document->save();

                    $activity->log($document, $owner, DocumentActivityAction::Uploaded);

                    return $document;
                });

                $stats['documents']++;
            }

            $shareSpec = $spec['share'] ?? null;
            $recipient = $shareSpec === null ? null : ($users[$shareSpec['with']] ?? null);

            if ($shareSpec !== null && $recipient !== null) {
                $share = DocumentShare::query()
                    ->where('document_id', $document->id)
                    ->where('shared_with_user_id', $recipient->id)
                    ->first();

                if ($share === null) {
                    /** @var CarbonInterface $sharedAt */
                    $sharedAt = $shareSpec['at'];

                    $share = $this->runAt($sharedAt, function () use ($document, $owner, $recipient, $shareSpec, $activity): DocumentShare {
                        $share = $document->shares()->create([
                            'shared_with_user_id' => $recipient->id,
                            'shared_by_user_id' => $owner->id,
                            'permission' => $shareSpec['permission'],
                            'expires_at' => null,
                            'revoked_at' => null,
                        ]);

                        $activity->log($document, $owner, DocumentActivityAction::Shared, [
                            'shareId' => $share->public_id,
                            'recipientId' => $recipient->public_id,
                            'permission' => $shareSpec['permission']->value,
                            'expiresAt' => null,
                        ]);

                        return $share;
                    });

                    $stats['document_shares']++;

                    if (($shareSpec['viewed_at'] ?? null) !== null) {
                        /** @var CarbonInterface $viewedAt */
                        $viewedAt = $shareSpec['viewed_at'];

                        $this->runAt($viewedAt, function () use ($document, $recipient, $share, $activity): void {
                            $activity->log($document, $recipient, DocumentActivityAction::Viewed, [
                                'shareId' => $share->public_id,
                            ]);
                        });
                    }
                }
            }

            $documents[$key] = $document;
        }

        return $documents;
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<string, Document>  $documents
     * @param  array<string, int>  $stats
     * @return array<string, Deal>
     */
    private function seedDeals(
        CarbonInterface $anchor,
        array $users,
        array $documents,
        DealService $deals,
        DealDocumentService $dealDocuments,
        EscrowService $escrows,
        array &$stats,
    ): array {
        $specs = [
            [
                'key' => 'd1',
                'title' => '[Demo] Northstar Ledger seed extension',
                'description' => '[Demo] Proposed seed extension to expand Northstar Ledger contractor payment workflows.',
                'entrepreneur' => 'ent1',
                'investor' => 'inv1',
                'initiated_by' => 'ent1',
                'currency' => DealCurrency::USD,
                'amount' => '450000.00',
                'expected_close_date' => $anchor->addDays(45)->toDateString(),
                'created_at' => $this->demoTime($anchor, 70, 10),
                'events' => [
                    ['type' => 'link_document', 'at' => $this->demoTime($anchor, 63, 10), 'actor' => 'ent1', 'document' => 'doc1'],
                ],
            ],
            [
                'key' => 'd2',
                'title' => '[Demo] VerdeGrid fleet analytics pilot financing',
                'description' => '[Demo] Early-stage financing discussion for the fictional VerdeGrid Analytics pilot rollout.',
                'entrepreneur' => 'ent2',
                'investor' => 'inv2',
                'initiated_by' => 'ent2',
                'currency' => DealCurrency::EUR,
                'amount' => '600000.00',
                'expected_close_date' => $anchor->addDays(60)->toDateString(),
                'created_at' => $this->demoTime($anchor, 60, 11),
                'events' => [
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 54, 15), 'actor' => 'inv2', 'status' => DealStatus::UnderDiscussion],
                    ['type' => 'link_document', 'at' => $this->demoTime($anchor, 43, 11), 'actor' => 'ent2', 'document' => 'doc2'],
                ],
            ],
            [
                'key' => 'd3',
                'title' => '[Demo] CareCircle clinic rollout round',
                'description' => '[Demo] Due diligence on CareCircle clinic partnerships and privacy operations.',
                'entrepreneur' => 'ent3',
                'investor' => 'inv3',
                'initiated_by' => 'ent3',
                'currency' => DealCurrency::GBP,
                'amount' => '320000.00',
                'expected_close_date' => $anchor->addDays(75)->toDateString(),
                'created_at' => $this->demoTime($anchor, 40, 9),
                'events' => [
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 34, 14), 'actor' => 'inv3', 'status' => DealStatus::UnderDiscussion],
                    ['type' => 'link_document', 'at' => $this->demoTime($anchor, 30, 10), 'actor' => 'ent3', 'document' => 'doc3'],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 25, 16), 'actor' => 'inv3', 'status' => DealStatus::DueDiligence],
                ],
            ],
            [
                'key' => 'd4',
                'title' => '[Demo] Kumo Robotics warehouse pilot growth round',
                'description' => '[Demo] Growth financing for Kumo Robotics compact warehouse picking systems.',
                'entrepreneur' => 'ent4',
                'investor' => 'inv1',
                'initiated_by' => 'ent4',
                'currency' => DealCurrency::USD,
                'amount' => '1250000.00',
                'expected_close_date' => $anchor->addDays(90)->toDateString(),
                'created_at' => $this->demoTime($anchor, 48, 13),
                'events' => [
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 42, 11), 'actor' => 'inv1', 'status' => DealStatus::UnderDiscussion],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 32, 15), 'actor' => 'inv1', 'status' => DealStatus::DueDiligence],
                    ['type' => 'link_document', 'at' => $this->demoTime($anchor, 31, 10), 'actor' => 'ent4', 'document' => 'doc4'],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 21, 14), 'actor' => 'inv1', 'status' => DealStatus::Negotiation],
                ],
            ],
            [
                'key' => 'd5',
                'title' => '[Demo] VerdeGrid Series A extension escrow',
                'description' => '[Demo] Accepted financing with an escrow awaiting simulated funding.',
                'entrepreneur' => 'ent2',
                'investor' => 'inv2',
                'initiated_by' => 'ent2',
                'currency' => DealCurrency::EUR,
                'amount' => '850000.00',
                'expected_close_date' => $anchor->addDays(30)->toDateString(),
                'created_at' => $this->demoTime($anchor, 55, 10),
                'events' => [
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 50, 13), 'actor' => 'inv2', 'status' => DealStatus::UnderDiscussion],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 42, 15), 'actor' => 'inv2', 'status' => DealStatus::Negotiation],
                    ['type' => 'link_document', 'at' => $this->demoTime($anchor, 36, 10), 'actor' => 'ent2', 'document' => 'doc6'],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 35, 16), 'actor' => 'inv2', 'status' => DealStatus::Accepted],
                    ['type' => 'escrow_create', 'at' => $this->demoTime($anchor, 34, 10), 'actor' => 'ent2'],
                ],
            ],
            [
                'key' => 'd6',
                'title' => '[Demo] Northstar Ledger working capital facility',
                'description' => '[Demo] Accepted facility with simulated escrow funds reserved by the investor.',
                'entrepreneur' => 'ent1',
                'investor' => 'inv1',
                'initiated_by' => 'ent1',
                'currency' => DealCurrency::USD,
                'amount' => '780000.00',
                'expected_close_date' => $anchor->addDays(40)->toDateString(),
                'created_at' => $this->demoTime($anchor, 62, 9),
                'events' => [
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 56, 11), 'actor' => 'inv1', 'status' => DealStatus::UnderDiscussion],
                    ['type' => 'link_document', 'at' => $this->demoTime($anchor, 55, 14), 'actor' => 'ent1', 'document' => 'doc1'],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 49, 10), 'actor' => 'inv1', 'status' => DealStatus::DueDiligence],
                    ['type' => 'link_document', 'at' => $this->demoTime($anchor, 48, 15), 'actor' => 'ent1', 'document' => 'doc5'],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 40, 13), 'actor' => 'inv1', 'status' => DealStatus::Negotiation],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 30, 16), 'actor' => 'inv1', 'status' => DealStatus::Accepted],
                    ['type' => 'escrow_create', 'at' => $this->demoTime($anchor, 29, 10), 'actor' => 'ent1'],
                    ['type' => 'escrow_fund', 'at' => $this->demoTime($anchor, 28, 11), 'actor' => 'inv1', 'idempotency_key' => 'demo-escrow-d6-fund'],
                ],
            ],
            [
                'key' => 'd7',
                'title' => '[Demo] Kumo Robotics pilot deployment escrow',
                'description' => '[Demo] Accepted deployment agreement with a simulated escrow release request awaiting investor approval.',
                'entrepreneur' => 'ent4',
                'investor' => 'inv3',
                'initiated_by' => 'ent4',
                'currency' => DealCurrency::GBP,
                'amount' => '540000.00',
                'expected_close_date' => $anchor->addDays(25)->toDateString(),
                'created_at' => $this->demoTime($anchor, 50, 12),
                'events' => [
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 44, 10), 'actor' => 'inv3', 'status' => DealStatus::UnderDiscussion],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 36, 15), 'actor' => 'inv3', 'status' => DealStatus::Negotiation],
                    ['type' => 'link_document', 'at' => $this->demoTime($anchor, 35, 10), 'actor' => 'ent4', 'document' => 'doc7'],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 25, 13), 'actor' => 'inv3', 'status' => DealStatus::Accepted],
                    ['type' => 'escrow_create', 'at' => $this->demoTime($anchor, 24, 10), 'actor' => 'inv3'],
                    ['type' => 'escrow_fund', 'at' => $this->demoTime($anchor, 23, 11), 'actor' => 'inv3', 'idempotency_key' => 'demo-escrow-d7-fund'],
                    ['type' => 'escrow_request_release', 'at' => $this->demoTime($anchor, 8, 15), 'actor' => 'ent4'],
                ],
            ],
            [
                'key' => 'd8',
                'title' => '[Demo] CareCircle early pilot allocation',
                'description' => '[Demo] Rejected early allocation after the investor chose to focus on later-stage healthcare opportunities.',
                'entrepreneur' => 'ent3',
                'investor' => 'inv1',
                'initiated_by' => 'inv1',
                'currency' => DealCurrency::USD,
                'amount' => '300000.00',
                'expected_close_date' => $anchor->addDays(20)->toDateString(),
                'created_at' => $this->demoTime($anchor, 33, 11),
                'events' => [
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 28, 14), 'actor' => 'inv1', 'status' => DealStatus::UnderDiscussion],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 22, 16), 'actor' => 'inv1', 'status' => DealStatus::Rejected],
                ],
            ],
            [
                'key' => 'd9',
                'title' => '[Demo] Northstar Ledger completed escrow facility',
                'description' => '[Demo] Closed demonstration deal with a fully released simulated escrow.',
                'entrepreneur' => 'ent1',
                'investor' => 'inv1',
                'initiated_by' => 'ent1',
                'currency' => DealCurrency::USD,
                'amount' => '950000.00',
                'expected_close_date' => $anchor->subDays(10)->toDateString(),
                'created_at' => $this->demoTime($anchor, 80, 9),
                'events' => [
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 74, 11), 'actor' => 'inv1', 'status' => DealStatus::UnderDiscussion],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 66, 10), 'actor' => 'inv1', 'status' => DealStatus::DueDiligence],
                    ['type' => 'link_document', 'at' => $this->demoTime($anchor, 65, 14), 'actor' => 'ent1', 'document' => 'doc1'],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 58, 15), 'actor' => 'inv1', 'status' => DealStatus::Negotiation],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 50, 13), 'actor' => 'inv1', 'status' => DealStatus::Accepted],
                    ['type' => 'escrow_create', 'at' => $this->demoTime($anchor, 49, 10), 'actor' => 'ent1'],
                    ['type' => 'escrow_fund', 'at' => $this->demoTime($anchor, 48, 11), 'actor' => 'inv1', 'idempotency_key' => 'demo-escrow-d9-fund'],
                    ['type' => 'escrow_request_release', 'at' => $this->demoTime($anchor, 20, 14), 'actor' => 'ent1'],
                    ['type' => 'escrow_release', 'at' => $this->demoTime($anchor, 19, 10), 'actor' => 'inv1', 'idempotency_key' => 'demo-escrow-d9-release'],
                    ['type' => 'transition', 'at' => $this->demoTime($anchor, 18, 16), 'actor' => 'ent1', 'status' => DealStatus::Closed],
                ],
            ],
        ];

        $result = [];

        foreach ($specs as $spec) {
            $entrepreneur = $users[$spec['entrepreneur']] ?? null;
            $investor = $users[$spec['investor']] ?? null;
            $initiator = $users[$spec['initiated_by']] ?? null;

            if ($entrepreneur === null || $investor === null || $initiator === null) {
                continue;
            }

            $existing = Deal::query()
                ->where('entrepreneur_id', $entrepreneur->id)
                ->where('investor_id', $investor->id)
                ->where('title', $spec['title'])
                ->first();

            if ($existing !== null) {
                $result[$spec['key']] = $existing;

                continue;
            }

            $counterpart = $initiator->is($entrepreneur) ? $investor : $entrepreneur;
            /** @var CarbonInterface $createdAt */
            $createdAt = $spec['created_at'];

            $deal = $this->runAt($createdAt, function () use ($deals, $initiator, $counterpart, $spec): Deal {
                return $deals->create($initiator, [
                    'counterpartId' => $counterpart->public_id,
                    'title' => $spec['title'],
                    'description' => $spec['description'],
                    'proposedAmount' => $spec['amount'],
                    'currency' => $spec['currency']->value,
                    'expectedCloseDate' => $spec['expected_close_date'],
                ]);
            });

            $stats['deals']++;

            $escrow = null;

            foreach ($spec['events'] as $event) {
                $actor = $users[$event['actor']] ?? null;

                if ($actor === null) {
                    continue;
                }

                /** @var CarbonInterface $at */
                $at = $event['at'];

                switch ($event['type']) {
                    case 'transition':
                        $this->runAt($at, function () use ($deals, $deal, $actor, $event): void {
                            $deals->transition($deal->fresh(), $actor, $event['status']);
                        });
                        break;

                    case 'link_document':
                        $document = $documents[$event['document']] ?? null;

                        if ($document !== null) {
                            $this->runAt($at, function () use ($dealDocuments, $deal, $document, $actor): void {
                                $dealDocuments->link($deal->fresh(), $document, $actor);
                            });
                        }
                        break;

                    case 'escrow_create':
                        $escrow = $this->runAt($at, function () use ($escrows, $actor, $deal) {
                            return $escrows->create($actor, $deal->fresh(), []);
                        });
                        $stats['escrows']++;
                        break;

                    case 'escrow_fund':
                        if ($escrow !== null) {
                            $this->runAt($at, function () use ($escrows, $escrow, $actor, $event): void {
                                $escrows->fund($escrow, $actor, $event['idempotency_key']);
                            });
                        }
                        break;

                    case 'escrow_request_release':
                        if ($escrow !== null) {
                            $escrow = $this->runAt($at, function () use ($escrows, $escrow, $actor) {
                                return $escrows->requestRelease($escrow, $actor);
                            });
                        }
                        break;

                    case 'escrow_release':
                        if ($escrow !== null) {
                            $escrow = $this->runAt($at, function () use ($escrows, $escrow, $actor, $event) {
                                return $escrows->release($escrow, $actor, $event['idempotency_key']);
                            });
                        }
                        break;

                    case 'escrow_refund':
                        if ($escrow !== null) {
                            $escrow = $this->runAt($at, function () use ($escrows, $escrow, $actor, $event) {
                                return $escrows->refund($escrow, $actor, $event['idempotency_key']);
                            });
                        }
                        break;

                    case 'escrow_cancel':
                        if ($escrow !== null) {
                            $escrow = $this->runAt($at, function () use ($escrows, $escrow, $actor, $event) {
                                return $escrows->cancel($escrow, $actor, $event['reason'] ?? null);
                            });
                        }
                        break;
                }
            }

            $result[$spec['key']] = $deal->fresh();
        }

        return $result;
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<string, int>  $stats
     */
    private function seedConversations(
        CarbonInterface $anchor,
        array $users,
        array &$stats,
    ): void {
        $specs = [
            [
                'first' => 'ent1',
                'second' => 'inv1',
                'messages' => [
                    ['sender' => 'ent1', 'at' => $this->demoTime($anchor, 67, 10, 15), 'body' => 'Hi Priya — thanks for accepting the collaboration request. I can walk you through Northstar\'s escrow workflow whenever convenient.'],
                    ['sender' => 'inv1', 'at' => $this->demoTime($anchor, 67, 11, 0), 'body' => 'Glad to connect. I reviewed the overview and would like to understand how milestone approvals are audited.'],
                    ['sender' => 'ent1', 'at' => $this->demoTime($anchor, 66, 9, 30), 'body' => 'I have shared the demo seed deck. Each milestone keeps a clear approval trail before funds are released.'],
                ],
            ],
            [
                'first' => 'ent2',
                'second' => 'inv2',
                'messages' => [
                    ['sender' => 'ent2', 'at' => $this->demoTime($anchor, 53, 9, 10), 'body' => 'Thanks for the conversation, Tomasz. Our pilot data covers depot charging patterns across three fleet types.'],
                    ['sender' => 'inv2', 'at' => $this->demoTime($anchor, 52, 14, 25), 'body' => 'That is useful context. Please share the operating model extract so we can review assumptions before the next call.'],
                    ['sender' => 'ent2', 'at' => $this->demoTime($anchor, 51, 10, 5), 'body' => 'The demo operating model is now shared with you. Happy to clarify any line items.'],
                ],
            ],
            [
                'first' => 'ent3',
                'second' => 'inv3',
                'messages' => [
                    ['sender' => 'ent3', 'at' => $this->demoTime($anchor, 33, 15, 0), 'body' => 'Hello Grace, I sent a collaboration request because CareCircle is preparing its first clinic rollout.'],
                    ['sender' => 'inv3', 'at' => $this->demoTime($anchor, 32, 9, 45), 'body' => 'Thanks, Sofia. I would be glad to look at the pilot report and discuss what success looks like for the clinics.'],
                ],
            ],
            [
                'first' => 'ent4',
                'second' => 'inv1',
                'messages' => [
                    ['sender' => 'ent4', 'at' => $this->demoTime($anchor, 41, 10, 0), 'body' => 'Hi Priya, I have shared the demo unit economics for our compact picking robot.'],
                    ['sender' => 'inv1', 'at' => $this->demoTime($anchor, 40, 13, 30), 'body' => 'Thanks, Kenji. I would like to discuss deployment costs and pilot conversion before we talk terms.'],
                    ['sender' => 'ent4', 'at' => $this->demoTime($anchor, 39, 9, 20), 'body' => 'That works for me. I will prepare a short summary of the warehouse pilot timeline for our next call.'],
                ],
            ],
        ];

        foreach ($specs as $spec) {
            $first = $users[$spec['first']] ?? null;
            $second = $users[$spec['second']] ?? null;

            if ($first === null || $second === null || $spec['messages'] === []) {
                continue;
            }

            $directKey = Conversation::directKeyFor($first->id, $second->id);

            if (Conversation::query()->where('direct_key', $directKey)->exists()) {
                continue;
            }

            $lastDefinition = $spec['messages'][count($spec['messages']) - 1];
            /** @var CarbonInterface $lastAt */
            $lastAt = $lastDefinition['at'];
            /** @var CarbonInterface $firstAt */
            $firstAt = $spec['messages'][0]['at'];

            $conversation = $this->runAt($firstAt, function () use ($first, $second, $directKey, $firstAt, $lastAt): Conversation {
                $conversation = new Conversation([
                    'type' => 'direct',
                    'direct_key' => $directKey,
                ]);
                $conversation->public_id = (string) Str::ulid();
                $conversation->timestamps = false;
                $conversation->created_at = $firstAt;
                $conversation->updated_at = $lastAt;
                $conversation->last_message_at = $lastAt;
                $conversation->save();

                $conversation->participants()->createMany([
                    ['user_id' => $first->id],
                    ['user_id' => $second->id],
                ]);

                return $conversation;
            });

            $stats['conversations']++;

            foreach ($spec['messages'] as $definition) {
                $sender = $definition['sender'] === 'first' ? $first : $second;
                /** @var CarbonInterface $messageAt */
                $messageAt = $definition['at'];

                $this->runAt($messageAt, function () use ($conversation, $sender, $definition, $messageAt): void {
                    $message = new Message([
                        'conversation_id' => $conversation->id,
                        'sender_id' => $sender->id,
                        'body' => $definition['body'],
                    ]);
                    $message->public_id = (string) Str::ulid();
                    $message->timestamps = false;
                    $message->created_at = $messageAt;
                    $message->updated_at = $messageAt;
                    $message->save();
                });

                $stats['messages']++;
            }

            $lastSender = $lastDefinition['sender'] === 'first' ? $first : $second;
            $recipientId = $lastSender->is($first) ? $second->id : $first->id;
            $previousAt = count($spec['messages']) > 1
                ? $spec['messages'][count($spec['messages']) - 2]['at']
                : null;

            $this->runAt($lastAt, function () use ($conversation, $lastSender, $recipientId, $lastAt, $previousAt): void {
                $conversation->participants()->where('user_id', $lastSender->id)->update(['last_read_at' => $lastAt]);
                $conversation->participants()->where('user_id', $recipientId)->update(['last_read_at' => $previousAt]);
            });
        }
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<string, Deal>  $deals
     * @param  array<string, int>  $stats
     */
    private function seedMeetings(
        CarbonInterface $anchor,
        array $users,
        array $deals,
        MeetingService $meetings,
        array &$stats,
    ): void {
        $future = static fn (int $days, int $hour, int $minute = 0): CarbonInterface => $anchor->addDays($days)->setTime($hour, $minute);

        $specs = [
            [
                'organizer' => 'inv1',
                'participants' => ['ent1'],
                'deal' => 'd6',
                'title' => '[Demo] Northstar Ledger due diligence review',
                'description' => '[Demo] Completed review of Northstar Ledger onboarding and contractor payment controls.',
                'agenda' => "1. Demo walkthrough\n2. Milestone approval flow\n3. Next steps",
                'starts_at' => $anchor->subDays(12)->setTime(15, 0),
                'ends_at' => $anchor->subDays(12)->setTime(16, 0),
                'created_at' => $this->demoTime($anchor, 15, 9),
                'responses' => [
                    ['user' => 'ent1', 'status' => MeetingInvitationStatus::Accepted, 'at' => $this->demoTime($anchor, 14, 10)],
                ],
                'final' => ['action' => 'complete', 'actor' => 'inv1', 'at' => $this->demoTime($anchor, 12, 16, 5)],
            ],
            [
                'organizer' => 'ent2',
                'participants' => ['inv2'],
                'deal' => 'd5',
                'title' => '[Demo] VerdeGrid Series A term sheet review',
                'description' => '[Demo] Completed review of the fictional term sheet summary and pilot assumptions.',
                'agenda' => "1. Pilot metrics\n2. Use of proceeds\n3. Open questions",
                'starts_at' => $anchor->subDays(9)->setTime(10, 0),
                'ends_at' => $anchor->subDays(9)->setTime(11, 0),
                'created_at' => $this->demoTime($anchor, 11, 9),
                'responses' => [
                    ['user' => 'inv2', 'status' => MeetingInvitationStatus::Accepted, 'at' => $this->demoTime($anchor, 10, 12)],
                ],
                'final' => ['action' => 'complete', 'actor' => 'ent2', 'at' => $this->demoTime($anchor, 9, 11, 5)],
            ],
            [
                'organizer' => 'ent4',
                'participants' => ['inv3'],
                'deal' => 'd7',
                'title' => '[Demo] Kumo Robotics pilot kickoff',
                'description' => '[Demo] Cancelled introductory session for the fictional warehouse pilot.',
                'agenda' => "1. Site selection\n2. Deployment schedule",
                'starts_at' => $anchor->subDays(3)->setTime(13, 0),
                'ends_at' => $anchor->subDays(3)->setTime(14, 0),
                'created_at' => $this->demoTime($anchor, 8, 9),
                'responses' => [
                    ['user' => 'inv3', 'status' => MeetingInvitationStatus::Accepted, 'at' => $this->demoTime($anchor, 7, 10)],
                ],
                'final' => [
                    'action' => 'cancel',
                    'actor' => 'ent4',
                    'at' => $this->demoTime($anchor, 6, 9, 30),
                    'reason' => '[Demo] Rescheduling to align with a pilot site visit.',
                ],
            ],
            [
                'organizer' => 'ent1',
                'participants' => ['inv1'],
                'deal' => 'd6',
                'title' => '[Demo] Northstar Ledger funding readiness sync',
                'description' => '[Demo] Upcoming check-in on simulated escrow funding readiness and documentation.',
                'agenda' => "1. Documentation checklist\n2. Escrow funding timing\n3. Milestone tracking",
                'starts_at' => $future(5, 14),
                'ends_at' => $future(5, 15),
                'created_at' => $this->demoTime($anchor, 1, 10),
                'responses' => [
                    ['user' => 'inv1', 'status' => MeetingInvitationStatus::Accepted, 'at' => $this->demoTime($anchor, 1, 12)],
                ],
                'final' => null,
            ],
            [
                'organizer' => 'inv2',
                'participants' => ['ent2'],
                'deal' => 'd5',
                'title' => '[Demo] VerdeGrid escrow funding check-in',
                'description' => '[Demo] Upcoming discussion about the pending simulated escrow for VerdeGrid.',
                'agenda' => "1. Confirm funding prerequisites\n2. Confirm wallet currency",
                'starts_at' => $future(3, 9),
                'ends_at' => $future(3, 9, 45),
                'created_at' => $anchor->subHours(2),
                'responses' => [],
                'final' => null,
            ],
            [
                'organizer' => 'inv3',
                'participants' => ['ent4'],
                'deal' => 'd7',
                'title' => '[Demo] Kumo Robotics release milestone review',
                'description' => '[Demo] Upcoming review of the release request for the fictional Kumo Robotics escrow.',
                'agenda' => "1. Deployment evidence\n2. Release approval steps",
                'starts_at' => $future(7, 11),
                'ends_at' => $future(7, 12),
                'created_at' => $anchor->subHour(),
                'responses' => [],
                'final' => null,
            ],
        ];

        foreach ($specs as $spec) {
            $organizer = $users[$spec['organizer']] ?? null;

            if ($organizer === null) {
                continue;
            }

            $participantUsers = [];

            foreach ($spec['participants'] as $participantKey) {
                $participant = $users[$participantKey] ?? null;

                if ($participant === null) {
                    continue 2;
                }

                $participantUsers[$participantKey] = $participant;
            }

            if ($participantUsers === []) {
                continue;
            }

            $existing = Meeting::query()
                ->where('organizer_id', $organizer->id)
                ->where('title', $spec['title'])
                ->first();

            if ($existing !== null) {
                continue;
            }

            $deal = $spec['deal'] === null ? null : ($deals[$spec['deal']] ?? null);

            if ($spec['deal'] !== null && $deal === null) {
                continue;
            }

            /** @var CarbonInterface $createdAt */
            $createdAt = $spec['created_at'];

            $meeting = $this->runAt($createdAt, function () use ($meetings, $organizer, $participantUsers, $spec, $deal): Meeting {
                return $meetings->create($organizer, [
                    'title' => $spec['title'],
                    'description' => $spec['description'],
                    'agenda' => $spec['agenda'],
                    'startsAt' => $spec['starts_at']->toIso8601String(),
                    'endsAt' => $spec['ends_at']->toIso8601String(),
                    'timezone' => 'UTC',
                    'meetingType' => MeetingType::Virtual->value,
                    'location' => null,
                    'dealId' => $deal?->public_id,
                    'participantIds' => array_map(
                        static fn (User $participant): string => $participant->public_id,
                        array_values($participantUsers),
                    ),
                ]);
            });

            $stats['meetings']++;

            foreach ($spec['responses'] as $response) {
                $responder = $participantUsers[$response['user']] ?? null;

                if ($responder === null) {
                    continue;
                }

                /** @var CarbonInterface $at */
                $at = $response['at'];

                $this->runAt($at, function () use ($meetings, $meeting, $responder, $response): void {
                    $meetings->respond($meeting->fresh(), $responder, $response['status']);
                });
            }

            $final = $spec['final'];

            if ($final === null) {
                continue;
            }

            $finalActor = $users[$final['actor']] ?? $organizer;
            /** @var CarbonInterface $at */
            $at = $final['at'];

            if ($final['action'] === 'complete') {
                $this->runAt($at, function () use ($meetings, $meeting, $finalActor): void {
                    $meetings->complete($meeting->fresh(), $finalActor);
                });
            } elseif ($final['action'] === 'cancel') {
                $this->runAt($at, function () use ($meetings, $meeting, $finalActor, $final): void {
                    $meetings->cancel($meeting->fresh(), $finalActor, $final['reason'] ?? null);
                });
            }
        }
    }

    private function demoTime(CarbonInterface $anchor, int $daysAgo, int $hour = 10, int $minute = 0): Carbon
    {
        return Carbon::instance($anchor->subDays($daysAgo)->setTime($hour, $minute));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function runAt(CarbonInterface $moment, Closure $callback): mixed
    {
        $previous = Carbon::getTestNow();
        Carbon::setTestNow(Carbon::instance($moment));

        try {
            return $callback();
        } finally {
            Carbon::setTestNow($previous);
        }
    }

    private function placeholderPdf(string $title): string
    {
        $safeTitle = str_replace(['\\', '(', ')'], ['', '[', ']'], $title);
        $stream = "BT /F1 12 Tf 72 720 Td ({$safeTitle} - demo placeholder) Tj ET\n";

        return "%PDF-1.4\n"
            ."1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            ."2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
            ."3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n"
            ."4 0 obj\n<< /Length ".strlen($stream)." >>\nstream\n".$stream."endstream\nendobj\n"
            ."5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n"
            ."trailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }
}
