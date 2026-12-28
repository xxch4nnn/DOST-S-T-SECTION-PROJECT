<?php

namespace App\Actions\Scholar;

use App\Models\Scholar;

class DeleteScholarAction
{
    /**
     * Delete a single scholar by ID.
     */
    public function deleteScholar(int $scholarID): bool
    {
        try {
            $scholar = Scholar::findOrFail($scholarID);
            $scholar->delete();

            return true;
        } catch (\Exception $e) {
            throw new \Exception('Unable to find scholar. (ID: '.$scholarID.')');
        }
    }
}
