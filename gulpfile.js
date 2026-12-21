const { rmSync, statSync } = require('node:fs');
const path = require('path');
const { parseArgs } = require('node:util');

const gulp = require('gulp');
const assets = require('./scripts/required-assets.cjs');
const zip = require('gulp-zip').default;
const changeFileContent = require('gulp-change-file-content');
const parseVersionString = require('parse-version-string').default;

const pkg = require('./package.json');

const currentVersion = pkg.version;
const currentVersionData = parseVersionString(pkg.version);
const bumpFiles = {
	// Version in the package file.
	'./package.json': /("version": ")[0-9][0-9.a-zA-Z-]*(",$)/gm,
	// Version in the readme file.
	'./readme.txt': /(^\* Stable tag: )[0-9][0-9.a-zA-Z-]*($)/gm,
	'./class-ghost-kit.php': [
		// Version in the file header.
		/(\* Version:\s\s+)[0-9][0-9.a-zA-Z-]*($)/gm,

		// Version in the constant definition.
		/(define\( 'GHOSTKIT_VERSION', ').*(' \);$)/gm,
	],
};

const zipPluginName = 'ghostkit';
const zipDist = 'dist-zip';
const zipFiles = [
	'assets/**/*',
	'build/**/*',
	'classes/**/*',
	'gutenberg/**/*',
	'languages/**/*',
	'settings/**/*',
	'index.php',
	'class-ghost-kit.php',
	'LICENSE.txt',
	'readme.txt',
	'wpml-config.xml',
	// SCSS sources are compiled into `build/`; nothing on a site reads them.
	'!assets/**/*.scss',
	'!gutenberg/**/*.scss',
	'!settings/**/*.scss',
];

// Bump current version number.
//  gulp bump --type major       : bumps 1.0.0
//  gulp bump --type minor       : bumps 0.1.0
//  gulp bump --type patch       : bumps 0.0.2
//  gulp bump --type prerelease  : bumps 0.0.1-alpha.2
gulp.task('bump', (done) => {
	let newVersion = '';

	const { type } = parseArgs({
		options: { type: { type: 'string' } },
		strict: false,
	}).values;
	const { major, minor, preReleaseType, preReleaseIncrement } =
		currentVersionData;
	let { patch } = currentVersionData;

	switch (type) {
		case 'major':
			newVersion = `${(major || 0) + 1}.0.0`;
			break;
		case 'minor':
			newVersion = `${major || 0}.${(minor || 0) + 1}.0`;
			break;
		case 'prerelease':
			if (!preReleaseIncrement) {
				patch = (patch || 0) + 1;
			}

			newVersion = `${major || 0}.${minor || 0}.${patch || 0}-${
				preReleaseType || 'alpha'
			}.${(preReleaseIncrement || 0) + 1}`;
			break;

		// patch
		default:
			newVersion = `${major || 0}.${minor || 0}.${(patch || 0) + 1}`;
			break;
	}

	Object.keys(bumpFiles).forEach((src) => {
		gulp.src(src)
			.pipe(
				changeFileContent((content) => {
					if (!Array.isArray(bumpFiles[src])) {
						bumpFiles[src] = [bumpFiles[src]];
					}

					bumpFiles[src].forEach((reg) => {
						content = content.replace(reg, `$1${newVersion}$2`);
					});

					return content;
				})
			)
			.pipe(
				gulp.dest((file) => {
					return path.dirname(file.path);
				})
			);
	});

	// eslint-disable-next-line no-console
	console.log(
		`Bumped version from %cv${currentVersion}%c to %cv${newVersion}`,
		'color: #f08d49',
		'',
		'color: #7ec699'
	);

	done();
});

gulp.task('zip-clean', async () => {
	rmSync(zipDist, { recursive: true, force: true });
});

gulp.task('zip-copy-files', () => {
	return gulp
		.src(zipFiles, { base: './', encoding: false })
		.pipe(gulp.dest(`dist-zip/${zipPluginName}`));
});

gulp.task('zip-pack', () => {
	for (const file of assets) {
		if (!statSync(path.join(zipDist, zipPluginName, file)).size) {
			throw new Error(`Empty asset in release package: ${file}`);
		}
	}

	return gulp
		.src(`${zipDist}/**/*`, {
			nodir: true,
			base: zipDist,
			encoding: false,
		})
		.pipe(zip(`${zipPluginName}.zip`))
		.pipe(gulp.dest(zipDist));
});

gulp.task('zip', gulp.series('zip-clean', 'zip-copy-files', 'zip-pack'));
