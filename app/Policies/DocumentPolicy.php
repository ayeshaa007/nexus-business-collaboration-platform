<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    public function view(User $viewer, Document $document): bool
    {
        return $document->isOwnedBy($viewer)
            || $document->activeShareFor($viewer) !== null;
    }

    public function download(User $viewer, Document $document): bool
    {
        if ($document->isOwnedBy($viewer)) {
            return true;
        }

        $share = $document->activeShareFor($viewer);

        return $share !== null && $share->allowsDownload();
    }

    public function share(User $viewer, Document $document): bool
    {
        return $document->isOwnedBy($viewer);
    }

    public function revokeShare(User $viewer, Document $document): bool
    {
        return $document->isOwnedBy($viewer);
    }

    public function delete(User $viewer, Document $document): bool
    {
        return $document->isOwnedBy($viewer);
    }

    public function viewActivity(User $viewer, Document $document): bool
    {
        return $this->view($viewer, $document);
    }
}
