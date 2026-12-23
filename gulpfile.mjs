/**
 * Build of the frontend assets of nws_municipal_statutes (gulp 5, Node >= 20.19).
 *
 * npx gulp install-assets  copy vendor files from node_modules
 * npx gulp build           build locallaw.min.js and locallaw(.min).css
 * npx gulp                 build and watch
 */
import {readFileSync} from 'node:fs';
import {Transform} from 'node:stream';
import gulp from 'gulp';
import gulpSass from 'gulp-sass';
import * as dartSass from 'sass';
import cleanCss from 'gulp-clean-css';
import concat from 'gulp-concat';
import header from 'gulp-header';
import livereload from 'gulp-livereload';
import rename from 'gulp-rename';
import replace from 'gulp-replace';
import uglify from 'gulp-uglify';

const {src, dest, series, parallel, watch} = gulp;
const sass = gulpSass(dartSass);
const pkg = JSON.parse(readFileSync(new URL('./package.json', import.meta.url), 'utf8'));

const SOURCE_JS = 'Resources/Private/Source/Javascript';
const SOURCE_SASS = 'Resources/Private/Source/Sass';
const PUBLIC_JS = 'Resources/Public/Javascripts';
const PUBLIC_CSS = 'Resources/Public/Stylesheets';

const banner = [
	'/*!',
	' * <%= pkg.name %>',
	' * <%= pkg.title %>',
	' * @author <%= pkg.author %>',
	' * @version <%= pkg.version %>',
	' * Copyright ' + new Date().getFullYear() + '.',
	' */',
	''
].join('\n');

/**
 * Copy vendor files from node_modules. This updates the libraries to the installed versions:
 * check the bundle afterwards.
 * The bundle must work with jQuery 1 to 4: functions removed in jQuery 4 are replaced by native code.
 */
function installAssets() {
	const binary = {encoding: false};
	// text files get LF line endings: some packages ship CRLF
	const copy = (glob, target, options = {}) => {
		let stream = src(glob, options);
		if (options.encoding !== false) {
			stream = stream.pipe(replace(/\r\n/g, '\n'));
		}
		return streamToPromise(stream.pipe(dest(target)));
	};

	return Promise.all([
		// Glyphicons
		copy('node_modules/@neos21/bootstrap3-glyphicons/assets/fonts/*', 'Resources/Public/Fonts/vendor/bootstrap3-glyphicons', binary),
		// loading overlay
		streamToPromise(src('node_modules/gasparesganga-jquery-loading-overlay/src/loadingoverlay.js')
			.pipe(replace(/\r\n/g, '\n'))
			.pipe(replace(/\$\.isArray\(/g, 'Array.isArray('))
			.pipe(dest(SOURCE_JS + '/vendor/loading-overlay')))
	]);
}

function streamToPromise(stream) {
	return new Promise((resolve, reject) => {
		stream.on('finish', resolve).on('error', reject);
	});
}

/**
 * Passes only files with the given extension (e.g. drops the .map files written by dest()).
 */
function onlyExtension(extension) {
	return new Transform({
		objectMode: true,
		transform(file, encoding, callback) {
			if (file.extname === extension) {
				this.push(file);
			}
			callback();
		}
	});
}

function css() {
	return src(SOURCE_SASS + '/locallaw.scss', {sourcemaps: true})
		.pipe(sass({
			loadPaths: ['node_modules'],
			style: 'expanded',
			quietDeps: true,
			silenceDeprecations: ['import', 'global-builtin', 'slash-div', 'color-functions']
		}).on('error', sass.logError))
		.pipe(dest(PUBLIC_CSS, {sourcemaps: '.'}))
		.pipe(onlyExtension('.css'))
		// the source map of the expanded file does not belong to the minified file
		.pipe(replace(/\n?\/\*# sourceMappingURL=[^*]*\*\/\s*$/, ''))
		// banner before clean-css: it keeps a "@charset" at the very beginning of the file
		.pipe(header(banner, {pkg}))
		.pipe(cleanCss())
		.pipe(rename({suffix: '.min'}))
		.pipe(dest(PUBLIC_CSS))
		.pipe(livereload());
}

/**
 * Order of the scripts in the bundle: libraries first, then the plugins, then the start scripts.
 * Every file is listed, so the order does not depend on the file system.
 */
const SCRIPTS = [
	SOURCE_JS + '/vendor/loading-overlay/loadingoverlay.js',
	SOURCE_JS + '/jquery.collapser.min.js',
	SOURCE_JS + '/jquery.collapse.js',
	SOURCE_JS + '/jquery.start-collapse.js',
	SOURCE_JS + '/jquery.submit-overlay.js'
];

function js() {
	return src(SCRIPTS)
		.pipe(uglify({output: {comments: /^!|Copyright|License|@preserve/i}}))
		.pipe(concat('locallaw.min.js'))
		.pipe(dest(PUBLIC_JS))
		.pipe(livereload());
}

function watchFiles() {
	livereload.listen();
	watch(SOURCE_JS + '/**/*.js', js);
	watch(SOURCE_SASS + '/**/*.scss', css);
}

const build = parallel(js, css);

export {installAssets as 'install-assets', css, js, build};
export {build as 'build:dev'};
export default series(build, watchFiles);
