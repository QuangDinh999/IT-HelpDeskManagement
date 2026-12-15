<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>IT Helpdesk API</title>
    <link rel="stylesheet" href="{{ route('docs.asset', ['asset' => 'swagger-ui.css'], absolute: false) }}">
</head>
<body>
<div id="swagger-ui"></div>
<script src="{{ route('docs.asset', ['asset' => 'swagger-ui-bundle.js'], absolute: false) }}"></script>
<script>
    SwaggerUIBundle({
        url: @json(route('docs.openapi', absolute: false)),
        dom_id: '#swagger-ui',
        validatorUrl: null,
        persistAuthorization: false,
        defaultModelsExpandDepth: -1,
    });
</script>
</body>
</html>
