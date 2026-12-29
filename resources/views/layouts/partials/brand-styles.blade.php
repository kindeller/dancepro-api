<style data-dancepro-brand>
    :root {
        color-scheme: light;
        --font-sans: "Avenir Next", Avenir, system-ui, sans-serif;

        --brand: #00a1dd;
        --highlight: #71d8ff;
        --brand-strong: #075f84;
        --navy: #031c40;
        --navigation-blue: #213845;
        --ink: #101820;
        --muted: #42545f;
        --outline: #8cb6cb;
        --line: #cfdae0;
        --paper: #f4f6f7;
        --panel: #fff;

        --soft: #dff4fc;
        --lavender: #edf0fc;
        --mint: #ebf7ef;
        --indigo: #465bb5;
        --ok: #18794e;
        --progress: #20a66a;

        --notice: #fff2c9;
        --warn: #865b00;
        --danger: #b42318;
        --gold: #e8ad24;
        --purple: #804bc7;
        --teal: #159c9c;
    }

    /* Preserve each layout's navigation and content density. */
    main, body > footer, :where(main) :where(button, input, select, textarea) {
        font-family: var(--font-sans);
    }
    :where(main) :is(h1, h2, h3, h4, strong, b, summary) { font-weight: 600; }
</style>
