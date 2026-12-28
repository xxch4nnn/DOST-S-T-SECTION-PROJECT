<?php

namespace App\Actions\Scholar;

use App\Models\Scholar;

class DeleteScholarsAction
{
    public function __construct(
        private readonly DeleteScholarAction $deleteScholarAction,
    ) {}

    /**
     * Force delete the scholars whose IDs are in the scholarIds array, even if there is at least one invalid scholarId passed.
     *
     * @param  array<int>  $scholarIds
     */
    public function deleteScholars(array $scholarIds): bool
    {
        $total = count($scholarIds);
        $deleted = 0;

        try {
            foreach ($scholarIds as $scholarId) {
                if (Scholar::find($scholarId) == null) {
                    continue;
                }

                $this->deleteScholarAction->deleteScholar($scholarId);
                $deleted++;
            }

            return true;
        } catch (\Exception $e) {
            throw new \Exception('Unable to delete all scholars.'." \n Deleted: ".$deleted.'/'.$total.'. Error: '.$e->getMessage());
        }
    }
}
