import nette from '@nette/vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { defineConfig, transformWithEsbuild } from 'vite';
import {viteStaticCopy} from "vite-plugin-static-copy";

export default defineConfig({
	plugins: [
		nette({
			entry: 'app.js',
		}),
		tailwindcss(),
        viteStaticCopy({
            targets: [
                { src: 'img/*', dest: '' },
                { src: 'favicon/*', dest: '' },
                // plain scripts outside the bundle (n:asset static:…, ?v= versioning), minified
                {
                    src: 'js/static/*.js',
                    dest: '',
                    transform: async (content, filename) =>
                        (await transformWithEsbuild(content, filename, { minify: true })).code,
                },
            ]
        })
	],

	build: {
        outDir: '../www/assets',
		emptyOutDir: true,
        watch: {
            include: ['assets', 'app']
        }
	},

	css: {
		devSourcemap: true,
	},
});
