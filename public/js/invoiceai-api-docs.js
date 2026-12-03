(() => {
    // Browse a local contract without executing requests, validating off-host or persisting credentials.
    const target = document.getElementById('invoiceai-swagger');
    if (!target) return;
    try {
        SwaggerUIBundle({
            domNode: target,
            url: target.dataset.specUrl,
            supportedSubmitMethods: [],
            persistAuthorization: false,
            validatorUrl: null,
            queryConfigEnabled: false,
            tryItOutEnabled: false,
            withCredentials: false,
            docExpansion: 'list',
            defaultModelsExpandDepth: -1,
            plugins: [() => ({
                wrapComponents: {
                    authorizeBtn: () => () => null,
                    authorizeOperationBtn: () => () => null,
                },
            })],
        });
    } catch (error) {
        document.getElementById('invoiceai-swagger-error').hidden = false;
    }
})();
