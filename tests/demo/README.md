# Ambiente de demonstração

Site em Twenty Twenty-Five com o plugin desta pasta, Rank Math e conteúdo em pt_BR e en. Serve para ver o plugin funcionando. Os testes automáticos ficam em `tests/e2e/`.

```bash
cd tests/demo
npx @wordpress/env start
npx @wordpress/env run cli bash wp-content/demo/setup.sh
```

- Site: http://localhost:8896 (pt_BR) e http://localhost:8896/en/ (en)
- Painel: http://localhost:8896/wp-admin — `admin` / `password`
- Configurações › Idiomas mostra os idiomas e as traduções de textos.

O `setup.sh` apaga posts, páginas e categorias antes de criar o conteúdo de novo. O `wp-env start` volta os links permanentes para o formato com data. Para usar `/%postname%/` de novo, rode o `setup.sh` ou `wp rewrite structure '/%postname%/' --hard`. O plugin funciona com os dois formatos.

O Twenty Twenty-Five é um tema de blocos e não registra locais de menu, então Aparência › Menus não aparece nele. O `mu-plugins/wpsl-demo.php`, que só existe neste ambiente, faz três coisas:

- registra o local "Menu principal", e o plugin cria "Menu principal (English)";
- mostra esse menu no cabeçalho pelo shortcode `[wpsl_demo_menu]`;
- dá estilo ao menu e ao seletor `[wpsl_language_switcher show="slug"]`.

O `header-menus.sh` cria os menus "Principal" (pt) e "Main (English)" e grava o cabeçalho numa template part no banco. Rode-o sozinho para refazer só os menus e o cabeçalho.
