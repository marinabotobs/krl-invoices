@extends('workspace.layout')

@section('title', 'Τεκμηρίωση API')

@section('css')
    <link rel="stylesheet" href="{{ asset('vendor/swagger-ui/swagger-ui.css') }}">
    <link rel="stylesheet" href="{{ asset('css/invoiceai-api-docs.css') }}?v={{ @filemtime(public_path('css/invoiceai-api-docs.css')) ?: '1' }}">
@endsection

@section('workspace')
    <div class="iai-api-docs">
        <header class="iai-api-docs-heading">
            <div>
                <span class="iai-eyecap">INVOICEAI DEVELOPERS</span>
                <h1>Τεκμηρίωση API</h1>
                <p>Διασυνδέστε το σύστημά σας με το αρχείο παραστατικών InvoiceAI.</p>
            </div>
            <a href="{{ route('api.tokens.index') }}" class="iai-work-primary">Διαχείριση API tokens</a>
        </header>

        <section class="iai-api-docs-start" aria-labelledby="api-quick-title">
            <div>
                <h2 id="api-quick-title">Ταυτοποίηση και παραδείγματα</h2>
                <p>Βασική διεύθυνση: <code>{{ url('/api') }}</code></p>
                <p>Δημιουργήστε token και χρησιμοποιήστε τις κεφαλίδες <code>Authorization: Bearer …</code> και <code>Accept: application/json</code>. Μην αποθηκεύετε tokens σε δημόσια αρχεία ή URLs.</p>
                <p>Στα λογιστικά γραφεία η μεταφόρτωση γίνεται από την καρτέλα του πελάτη στην εφαρμογή, όχι μέσω API.</p>
            </div>
            <div class="iai-api-docs-links">
                <a class="iai-work-secondary" href="{{ route('api.documentation.openapi') }}" download="invoiceai.openapi.json">OpenAPI JSON</a>
                <a class="iai-work-secondary" href="{{ route('api.documentation.markdown') }}">Οδηγός Markdown</a>
            </div>
        </section>

        <section class="iai-api-docs-reference" aria-labelledby="api-ref-title">
            <h2 id="api-ref-title">Αναφορά endpoints</h2>
            <p>Περιήγηση Swagger μόνο. Η σελίδα δεν εκτελεί αιτήματα και δεν χρειάζεται να εισαγάγετε token.</p>
            <noscript><p>Για την προβολή Swagger απαιτείται JavaScript. Ο οδηγός Markdown και το OpenAPI JSON διατίθενται στα παραπάνω κουμπιά.</p></noscript>
            <div id="invoiceai-swagger" data-spec-url="{{ route('api.documentation.openapi', absolute: false) }}"></div>
            <p id="invoiceai-swagger-error" role="status" hidden>Η προβολή Swagger δεν ήταν διαθέσιμη. Χρησιμοποιήστε το OpenAPI JSON ή τον οδηγό Markdown πιο πάνω.</p>
        </section>
    </div>
@endsection

@section('js')
    <script defer src="{{ asset('vendor/swagger-ui/swagger-ui-bundle.js') }}"></script>
    <script defer src="{{ asset('js/invoiceai-api-docs.js') }}?v={{ @filemtime(public_path('js/invoiceai-api-docs.js')) ?: '1' }}"></script>
@endsection
