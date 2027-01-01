<x-layout>
    <h1 class="h3">Book a room</h1>
    <p>Enter the email address we have for you.</p>

    @if (session('message'))
        <div class="alert alert-success">{{ session('message') }}</div>
    @endif

    <form method="POST" action="{{ route('booking.send-link') }}">
        @csrf
        <x-honeypot />
        <input type="email" name="email" class="form-control mb-2" aria-label="Email address" required>
        @error('email') <div class="text-danger mb-2">{{ $message }}</div> @enderror
        <button class="btn btn-primary">Email me a sign-in link</button>
    </form>
</x-layout>