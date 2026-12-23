<?php

namespace App\Modules\ProjectIntake\Events;

use App\Modules\ProjectIntake\Models\ProjectRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ProjectRequestApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly ProjectRequest $projectRequest,
        public readonly ?int $approvedByUserId = null,
    ) {}
}
