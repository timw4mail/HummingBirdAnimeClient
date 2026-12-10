import fs from 'node:fs/promises';
import esbuild from 'esbuild';

const args = new Set(process.argv.slice(2));
const watch = args.has('--watch');
const onlyCss = args.has('--css');
const onlyJs = args.has('--js');
const buildCss = onlyCss || ! onlyJs;
const buildJs = onlyJs || ! onlyCss;

const jsConfig = {
	entryPoints: {
		'scripts.min': 'js/index.js',
		'tables.min': 'js/base/sort-tables.js',
	},
	outdir: '../public/js',
	bundle: true,
	minify: true,
	sourcemap: true,
	target: 'es2018',
	format: 'iife',
};

const autoCssPlugin = {
	name: 'auto-css',
	setup(build) {
		build.onEnd(async (result) => {
			if (result.errors.length > 0) {
				return;
			}
			const [lightCss, darkOverride] = await Promise.all([
				fs.readFile('../public/css/light.min.css', 'utf-8'),
				esbuild.build({
					entryPoints: ['css/src/dark-override.css'],
					bundle: true,
					minify: true,
					write: false,
				}),
			]);
			const darkCss = darkOverride.outputFiles[0].text.trim();
			await fs.writeFile(
				'../public/css/auto.min.css',
				`${lightCss.trim()}@media (prefers-color-scheme:dark){${darkCss}}\n`,
			);
		});
	},
};

const cssConfig = {
	entryPoints: {
		'light.min': 'css/light.css',
		'dark.min': 'css/dark.css',
	},
	outdir: '../public/css',
	bundle: true,
	minify: true,
	plugins: [autoCssPlugin],
};

const configs = [
	...(buildCss ? [cssConfig] : []),
	...(buildJs ? [jsConfig] : []),
];

if (watch) {
	await Promise.all(
		configs.map(async (cfg) => {
			const ctx = await esbuild.context(cfg);
			await ctx.watch();
		}),
	);
	console.log('Watching for changes...');
} else {
	await Promise.all(configs.map((cfg) => esbuild.build(cfg)));
}
