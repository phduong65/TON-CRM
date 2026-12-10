<?php

namespace App\Http\Requests;

use App\Models\Team;
use Illuminate\Validation\Rule;

class UpdateTeamRequest extends StoreTeamRequest
{
    protected function team(): ?Team
    {
        $team = $this->route('team');

        return $team instanceof Team ? $team : null;
    }

    protected function codeRule(): array
    {
        return ['required', 'string', 'max:50', Rule::unique('teams', 'code')->ignore($this->team()?->id)->whereNull('deleted_at')];
    }
}
