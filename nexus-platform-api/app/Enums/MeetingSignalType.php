<?php

namespace App\Enums;

enum MeetingSignalType: string
{
    case Offer = 'offer';
    case Answer = 'answer';
    case Ice = 'ice';
    case MediaState = 'media_state';
    case ScreenState = 'screen_state';
    case PeerLeft = 'peer_left';
    case RoomEnded = 'room_ended';

    /**
     * Signal types a browser is allowed to submit. Server-only lifecycle
     * signals are excluded so clients cannot forge a room end.
     *
     * @return array<int, string>
     */
    public static function clientValues(): array
    {
        return [
            self::Offer->value,
            self::Answer->value,
            self::Ice->value,
            self::MediaState->value,
            self::ScreenState->value,
            self::PeerLeft->value,
        ];
    }

    public function requiresTarget(): bool
    {
        return in_array($this, [self::Offer, self::Answer, self::Ice], true);
    }
}
