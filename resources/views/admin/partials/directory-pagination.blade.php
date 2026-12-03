<footer class="iai-directory-footer">
    <span>{{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} από {{ number_el($records->total()) }}</span>
    @if($records->hasPages())
        <nav aria-label="{{ $label }}">
            @if($records->previousPageUrl())<a href="{{ $records->previousPageUrl() }}" rel="prev">Προηγούμενη</a>@endif
            <span>Σελίδα {{ $records->currentPage() }} από {{ $records->lastPage() }}</span>
            @if($records->nextPageUrl())<a href="{{ $records->nextPageUrl() }}" rel="next">Επόμενη</a>@endif
        </nav>
    @endif
</footer>
