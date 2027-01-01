<x-layout>
    <form method="POST" action="{{ route('booking.sign-out') }}" class="text-end">
        @csrf
        <button class="btn btn-link">Sign out</button>
    </form>

    <livewire:venue-booking />
</x-layout>