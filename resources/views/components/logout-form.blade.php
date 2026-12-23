@props(['dashboard' => false])

<form method="POST" action="{{ route('logout') }}" class="m-0 w-100">
    @csrf
    @if ($dashboard)
        <button type="submit" class="logout-button w-100 border-0 bg-transparent">
            <em class="icon ni ni-signout"></em><span>Sign out</span>
        </button>
    @else
        <button type="submit" class="dropdown-item">
            <i class="fa fa-power-off"></i>Sign out
        </button>
    @endif
</form>
