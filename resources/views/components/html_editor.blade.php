{{-- Rich text editor. editorType: 'simple' (basic formatting), 'advanced' (adds media and page breaks) or empty (full toolbar). --}}
<style>
    .ck-editor__editable[role="textbox"] {
        /* editing area */
        min-height: 300px;
    }
</style>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5.css" integrity="sha384-9RaVG8fjTAXsLD7tnWk5cQ97QdszqU7ijKPWkgpUTztXNq7mcMCiq5ocl3SolBnc" crossorigin="anonymous">
<script src="https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/browser/ckeditor5.umd.js" integrity="sha384-44hSdn9OEsjZ+qzS7j9BuVjSr6RT4ZygC64PVAXOn5hIek3eZngeCCsYo9InPAgA" crossorigin="anonymous"></script>
{{-- CKEditor applies any loaded translation, so only the file of the app locale is loaded (es-ES and es-MX use es). English needs none. --}}
@php
    $editorTranslationHashes = [
        'de' => 'gGlry97t9SjCNvooV2zF30ET72lbCHPgtP5LBj+cpd1pzPyq8IFlpCC8s9tDQfZ5',
        'es' => 'j9VVn//Ts+3dSRFmNwSzI+70+Hs7EdzGhLeB9VZt+ciH41P/Byzp9Df83X0kkyJN',
        'fr' => 'Xw+yd2/awZ1Jj+Uf6SFFFMgGIuf++gPmObyyi9aDCcu6kRE4dCFVHygYktoKkcYx',
        'it' => 'f/k2Gq/no0pDmvNSbGJK7wAF7+zp9H43cQpfJoNnlkPAGbbNtoTWe6a9iYZXHpL/',
        'pt' => 'wlNCpQM5GZgZ+p25f2BXm1FijwzrmYXJrfsh9mkx5dD5AQp3H1oS3X75BkDgMDet',
    ];
    $editorLanguage = strtolower(explode('-', app()->getLocale())[0]);
    $hasEditorTranslation = array_key_exists($editorLanguage, $editorTranslationHashes);
@endphp
@if($hasEditorTranslation)
<script src="https://cdn.jsdelivr.net/npm/ckeditor5@49.2.0/dist/translations/{{ $editorLanguage }}.umd.js" integrity="sha384-{{ $editorTranslationHashes[$editorLanguage] }}" crossorigin="anonymous"></script>
@endif

<script>
    window.editor;

    (() => {
        const {
            ClassicEditor, Alignment, Autoformat, AutoLink, Base64UploadAdapter, BlockQuote, Bold, Code, CodeBlock, Essentials,
            FindAndReplace, FontBackgroundColor, FontColor, FontFamily, FontSize, GeneralHtmlSupport, Heading, HorizontalLine,
            HtmlEmbed, Image, ImageCaption, ImageInsert, ImageResize, ImageStyle, ImageToolbar, ImageUpload, Indent, IndentBlock,
            Italic, Link, List, ListProperties, MediaEmbed, Mention, PageBreak, Paragraph, PasteFromOffice, RemoveFormat,
            SourceEditing, SpecialCharacters, SpecialCharactersEssentials, Strikethrough, Subscript, Superscript, Table,
            TableToolbar, TextPartLanguage, TodoList, Underline
        } = CKEDITOR;
        // The simple editor does not load raw HTML features, so stored embed markup is never previewed or executed.
        const isSimpleEditor = {{ ($editorType ?? null) === 'simple' ? 'true' : 'false' }};
        const rawHtmlPlugins = [HtmlEmbed, SourceEditing];

        ClassicEditor.create(document.getElementById("{{ $id }}"), {
            // Open source (GPL) distribution loaded from npm; the ckeditor.com CDN requires a commercial key.
            licenseKey: 'GPL',
            plugins: [
                Alignment, Autoformat, AutoLink, Base64UploadAdapter, BlockQuote, Bold, Code, CodeBlock, Essentials,
                FindAndReplace, FontBackgroundColor, FontColor, FontFamily, FontSize, GeneralHtmlSupport, Heading, HorizontalLine,
                HtmlEmbed, Image, ImageCaption, ImageInsert, ImageResize, ImageStyle, ImageToolbar, ImageUpload, Indent, IndentBlock,
                Italic, Link, List, ListProperties, MediaEmbed, Mention, PageBreak, Paragraph, PasteFromOffice, RemoveFormat,
                SourceEditing, SpecialCharacters, SpecialCharactersEssentials, Strikethrough, Subscript, Superscript, Table,
                TableToolbar, TextPartLanguage, TodoList, Underline
            ].filter(plugin => ! isSimpleEditor || ! rawHtmlPlugins.includes(plugin)),
            @if($hasEditorTranslation)
            translations: [CKEDITOR_TRANSLATIONS],
            @endif
            language: '{{ $hasEditorTranslation ? $editorLanguage : 'en' }}',
            // https://ckeditor.com/docs/ckeditor5/latest/features/toolbar/toolbar.html#extended-toolbar-configuration-format
            toolbar: {
                items: [
                    @if(($editorType ?? null) === 'simple')
                    'heading', '|',
                    'bold', 'italic', 'link', 'bulletedList', 'numberedList', '|',
                    'outdent', 'indent', '|',
                    'insertTable', 'blockQuote', '|',
                    'undo', 'redo'
                    @else
                        'findAndReplace', 'selectAll', '|',
                        'heading', '|',
                        'bold', 'italic', 'strikethrough', 'underline', 'code', 'subscript', 'superscript', 'removeFormat', '|',
                        'bulletedList', 'numberedList', 'todoList', '|',
                        'outdent', 'indent', '|',
                        'undo', 'redo',
                        '-',
                        'fontSize', 'fontFamily', 'fontColor', 'fontBackgroundColor', '|',
                        'alignment', '|',
                        'link', 'insertImage', 'insertTable',
                        @if(!empty($editorType) && $editorType == 'advanced')
                            'mediaEmbed',
                        @endif
                        'codeBlock', 'htmlEmbed', '|',
                        'specialCharacters', 'horizontalLine',
                        @if(!empty($editorType) && $editorType == 'advanced')
                        'pageBreak',
                        @endif
                        '|',
                        'textPartLanguage', '|',
                        'sourceEditing'
                    @endif
                ],
                shouldNotGroupWhenFull: true
            },
            image: {
                toolbar: ['imageTextAlternative', 'toggleImageCaption', '|', 'imageStyle:inline', 'imageStyle:block', 'imageStyle:side']
            },
            table: {
                contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells']
            },
            list: {
                properties: {
                    styles: true,
                    startIndex: true,
                    reversed: true
                }
            },
            // https://ckeditor.com/docs/ckeditor5/latest/features/headings.html#configuration
            heading: {
                options: [
                    { model: 'paragraph', title: 'Paragraph', class: 'ck-heading_paragraph' },
                    { model: 'heading1', view: 'h1', title: 'Heading 1', class: 'ck-heading_heading1' },
                    { model: 'heading2', view: 'h2', title: 'Heading 2', class: 'ck-heading_heading2' },
                    { model: 'heading3', view: 'h3', title: 'Heading 3', class: 'ck-heading_heading3' },
                    { model: 'heading4', view: 'h4', title: 'Heading 4', class: 'ck-heading_heading4' },
                    { model: 'heading5', view: 'h5', title: 'Heading 5', class: 'ck-heading_heading5' },
                    { model: 'heading6', view: 'h6', title: 'Heading 6', class: 'ck-heading_heading6' }
                ]
            },
            // https://ckeditor.com/docs/ckeditor5/latest/features/editor-placeholder.html#using-the-editor-configuration
            placeholder: '{{ __($placeholder) }}',
            // https://ckeditor.com/docs/ckeditor5/latest/features/font.html#configuring-the-font-family-feature
            fontFamily: {
                options: [
                    'default',
                    'Arial, Helvetica, sans-serif',
                    'Courier New, Courier, monospace',
                    'Georgia, serif',
                    'Lucida Sans Unicode, Lucida Grande, sans-serif',
                    'Tahoma, Geneva, sans-serif',
                    'Times New Roman, Times, serif',
                    'Trebuchet MS, Helvetica, sans-serif',
                    'Verdana, Geneva, sans-serif'
                ],
                supportAllValues: true
            },
            // https://ckeditor.com/docs/ckeditor5/latest/features/font.html#configuring-the-font-size-feature
            fontSize: {
                options: [ 10, 12, 14, 'default', 18, 20, 22 ],
                supportAllValues: true
            },
            // Be careful with the setting below. It instructs CKEditor to accept ALL HTML markup.
            // https://ckeditor.com/docs/ckeditor5/latest/features/general-html-support.html#enabling-all-html-features
            htmlSupport: {
                allow: [
                    {
                        name: /.*/,
                        attributes: true,
                        classes: true,
                        styles: true
                    }
                ]
            },
            // Previews would run the stored embed HTML without sanitizing it, so the embed shows its source instead.
            // https://ckeditor.com/docs/ckeditor5/latest/features/html-embed.html#content-previews
            htmlEmbed: {
                showPreviews: false
            },
            // https://ckeditor.com/docs/ckeditor5/latest/features/link.html#custom-link-attributes-decorators
            link: {
                decorators: {
                    addTargetToExternalLinks: true,
                    defaultProtocol: 'https://',
                    toggleDownloadable: {
                        mode: 'manual',
                        label: 'Downloadable',
                        attributes: {
                            download: 'file'
                        }
                    }
                }
            },
            // https://ckeditor.com/docs/ckeditor5/latest/features/mentions.html#configuration
            mention: {
                feeds: [
                    {
                        marker: '@',
                        feed: [
                            '@apple', '@bears', '@brownie', '@cake', '@cake', '@candy', '@canes', '@chocolate', '@cookie', '@cotton', '@cream',
                            '@cupcake', '@danish', '@donut', '@dragée', '@fruitcake', '@gingerbread', '@gummi', '@ice', '@jelly-o',
                            '@liquorice', '@macaroon', '@marzipan', '@oat', '@pie', '@plum', '@pudding', '@sesame', '@snaps', '@soufflé',
                            '@sugar', '@sweet', '@topping', '@wafer'
                        ],
                        minimumCharacters: 1
                    }
                ]
            }
        }).then( newEditor => {
            window.editor = newEditor;
        } );
    })();

    function addVariable2Editor(id, str)
    {
        let variable = "\{\{" + str + "\}\}";
        let content = window.editor.getData();
        window.editor.setData(content+' '+variable);
    }
</script>
