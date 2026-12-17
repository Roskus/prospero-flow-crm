@if (\App\Services\PdfRenderService::usesCjkFont())
        @font-face { font-family: 'Noto Sans JP'; font-style: normal; font-weight: normal; src: url('{{ resource_path('fonts/NotoSansJP-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Noto Sans JP'; font-style: normal; font-weight: bold; src: url('{{ resource_path('fonts/NotoSansJP-Bold.ttf') }}') format('truetype'); }
        body { font-family: 'Noto Sans JP', sans-serif; }
@endif
