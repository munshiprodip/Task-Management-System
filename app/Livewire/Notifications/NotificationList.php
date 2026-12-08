<?php

namespace App\Livewire\Notifications;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Notifications')]
class NotificationList extends Component
{
    use WithPagination;

    public function markAllRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
        session()->flash('status', 'All notifications marked as read.');
    }

    public function render()
    {
        $notifications = Auth::user()->notifications()->orderByDesc('created_at')->paginate(20);

        return view('livewire.notifications.notification-list', [
            'notifications' => $notifications,
        ]);
    }
}
