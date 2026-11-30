<div class="wishlist">
    @once
    <style>
        .social_wishlist_btn .wishlist button i { position: relative; top: 1px; font-size: 14px; left: 1px; }
        .blue-heart .wishlist button i { position: relative; top: 0px; left: 0px; color: var(--color-primary-blue); font-size: 14px; }
    </style>
    @endonce
    <button type="button" wire:click="toggleWishlist" aria-label="{{ $isInWishlist ? 'Remove from wishlist' : 'Add to wishlist' }}" style="background:transparent;border:none;padding:0;margin:0;line-height:1;cursor:pointer;color:inherit;">
        @if ($isInWishlist)
            <i class="fas fa-heart text-red-600 hover:text-red-700"></i>
        @else
            <i class="far fa-heart text-gray-600 hover:text-red-600"></i>
        @endif
    </button>
    
    <script>
        if (!window.__wishlistListenersAttached) {
            window.__wishlistListenersAttached = true;
            window.addEventListener('wishlist:added', () => {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Added to Wishlist',
                        toast: true,
                        position: 'top-end',
                        timer: 2000,
                        showConfirmButton: false,
                    });
                }
            });

            window.addEventListener('wishlist:removed', () => {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'info',
                        title: 'Removed from Wishlist',
                        toast: true,
                        position: 'top-end',
                        timer: 2000,
                        showConfirmButton: false,
                    });
                }
            });
        }
    </script>
</div>
