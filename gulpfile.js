// Load plugins
const gulp = require("gulp");
const plumber = require("gulp-plumber");
const sass = require("gulp-sass")(require("sass"));
const notify = require("gulp-notify");
const wpPot = require("gulp-wp-pot");
const clean = require("gulp-clean");
const rename = require("gulp-rename");
const sourcemaps = require("gulp-sourcemaps");
const zip = require("gulp-zip");
const cleanCSS = require("gulp-clean-css");
const uglify = require("gulp-uglify");
const package = require("./package.json");

// Paths
const paths = {
  scss: {
    src: "src/Frontend/assets/css/**/*.css",
    dest: "src/Frontend/assets/css/",
  },
  admin_css: {
    src: "src/Admin/assets/css/*.css",
    dest: "src/Admin/assets/css/",
  },
  js: {
    src: "src/Frontend/assets/js/**/*.js",
    dest: "src/Frontend/assets/js/",
  },
  admin_js: {
    src: "src/Admin/assets/js/*.js",
    dest: "src/Admin/assets/js/",
  },
};

// Error handler
const onError = function (err) {
  notify.onError({
    title: "Gulp",
    subtitle: "Failure!",
    message: "Error: <%= error.message %>",
    sound: "Basso",
  })(err);
  this.emit("end");
};

// Generate .pot file
gulp.task("makepot-php", function () {
  return (
    gulp
      .src("**/*.php")
      .pipe(
        plumber({
          errorHandler: onError,
        })
      )
      .pipe(
        wpPot({
          domain: "eventful",
          package: "Eventful",
        })
      )
      // Change Plugin File Name
      .pipe(gulp.dest("languages/eventful.pot"))
  );
});

// Add the JavaScript strings (admin app, block editor panel) with references to
// the shipped files, so `wp i18n make-json` names the JSON files the way
// wp_set_script_translations() looks for them. See tools/makepot-js.js.
gulp.task("makepot-js", function (done) {
  const stats = require("./tools/makepot-js.js")({
    pot: "languages/eventful.pot",
    domains: ["eventful"],
    scripts: [
      { ref: "src/Admin/assets/app/eventful-admin-app.js", src: ["eventful-admin/src", "core/admin-src"] },
      { ref: "core/assets/admin/event-panel.js", src: ["core/assets/admin/event-panel.js"] },
    ],
  });
  console.log(`makepot-js: ${stats.added} added, ${stats.referenced} referenced, ${stats.skipped.length} skipped`);
  stats.skipped.forEach((s) => console.log(`  not a literal: ${s}`));
  done();
});

gulp.task("makepot", gulp.series("makepot-php", "makepot-js"));

// Clean zip and build directories
gulp.task("clean-zip", function () {
  return gulp
    .src("./*.zip", {
      read: false,
      allowEmpty: true,
    })
    .pipe(clean());
});

gulp.task("clean-build", function () {
  return gulp
    .src("./build", {
      read: false,
      allowEmpty: true,
    })
    .pipe(clean());
});

// Copy files to build directory
gulp.task("copy", function () {
  return gulp
    .src([
      "./**/*.*",
      "!./build/**",
      // The React admin's source tree and its own node_modules: only the
      // built bundle under src/Admin/assets/app ships. The root node_modules
      // exclusion below does not cover a nested one, so without this the
      // release zip picks up the whole dependency tree.
      "!./eventful-admin/**",
      // Build scripts, not runtime code.
      "!./tools/**",
      "!src/Frontend/assets/**/*.map",
      "!src/Frontend/assets/react/**",
      "!src/Frontend/assets/scss/**",
      "!src/Frontend/assets/sass/**",
      "!src/Frontend/assets/.sass-cache",
      "!./node_modules/**",
      "!./v2-library/**",
      "!./test/**",
      "!./.docz/**",
      "!./**/*.zip",
      "!.github",
      "!.vscode",
      "!./readme.md",
      "!./RELEASING.md",
      // Internal planning docs (standalone project); not runtime code.
      "!./docs/**",
      "!.DS_Store",
      "!./**/.DS_Store",
      "!./.claude/**",
      "!./**/.gitignore",
      "!./**/.claude/**",
      "!./LICENSE.txt",
      "!./icofont-collection.txt",
      "!./*.lock",
      "!./*.js",
      "!./*.json",
      "!yarn-error.log",
      "!bin/**",
      "!tests/**",
      "!.env",
      "!vendor/bin/**",
      "!vendor/doctrine/**",
      "!vendor/myclabs/**",
      "!vendor/nikic/**",
      "!vendor/phar-io/**",
      "!vendor/phpdocumentor/**",
      "!vendor/phpspec/**",
      "!vendor/phpunit/**",
      "!vendor/sebastian/**",
      "!vendor/theseer/**",
      "!vendor/webmozart/**",
      "!vendor/yoast/**",
      "!vendor/dealerdirect/**",
      "!vendor/phpcsstandards/**",
      "!vendor/squizlabs/**",
      "!vendor/wp-coding-standards/**",
      "!.phpunit.result.cache",
      "!.travis.yml",
      "!phpunit.xml.dist",
      "!phpunit.xml",
      "!phpcs.xml",
      "!phpcs.xml.dist",
      "!src/Frontend/assets/css/fonts/icofont.eot",
      "!src/Frontend/assets/css/fonts/icofont.svg",
      "!src/Frontend/assets/css/fonts/icofont.ttf",
      "!src/Admin/GutenbergBlock/src/**",
      "!src/Admin/GutenbergBlock/node_modules/**",
      "!src/Admin/GutenbergBlock/package.json",
      "!src/Admin/GutenbergBlock/yarn.lock",
      "!src/Admin/GutenbergBlock/package-lock.json",
      "composer.json",
    ])
    .pipe(gulp.dest("build/eventful/"));
});

// Create a zip file
gulp.task("make-zip", function () {
  return gulp
    .src("./build/**/*.*")
    .pipe(zip(`eventful-v${package.version}.zip`))
    .pipe(gulp.dest("./"));
});
// Clean only minified JavaScript files
gulp.task("cleanMinifiedCSS", function () {
  return gulp
    .src(`${paths.scss.dest}/*.min.css`, { read: false, allowEmpty: true })
    .pipe(clean());
});
gulp.task("cleanMinifiedAdminCSS", function () {
  return gulp
    .src(`${paths.admin_css.dest}/*.min.css`, { read: false, allowEmpty: true })
    .pipe(clean());
});
// Clean only minified JavaScript files
gulp.task("cleanMinifiedJs", function () {
  return gulp
    .src(`${paths.js.dest}/*.min.js`, { read: false, allowEmpty: true })
    .pipe(clean());
});
gulp.task("cleanMinifiedAdminJs", function () {
  return gulp
    .src(`${paths.admin_js.dest}/*.min.js`, { read: false, allowEmpty: true })
    .pipe(clean());
});
// Minify CSS
gulp.task("minify-css", function () {
  return gulp
    .src(paths.scss.src)
    .pipe(sass().on("error", sass.logError))
    .pipe(cleanCSS())
    .pipe(rename({ suffix: ".min" }))
    .pipe(gulp.dest(paths.scss.dest));
});
gulp.task("minify-admin-css", function () {
  return gulp
    .src(paths.admin_css.src)
    .pipe(sass().on("error", sass.logError))
    .pipe(cleanCSS())
    .pipe(rename({ suffix: ".min" }))
    .pipe(gulp.dest(paths.admin_css.dest));
});


// Minify JS
gulp.task("minify-js", function () {
  return gulp
    .src(paths.js.src)
    .pipe(uglify())
    .pipe(rename({ suffix: ".min" }))
    .pipe(gulp.dest(paths.js.dest));
});

gulp.task("minify-admin-js", function () {
  return gulp
    .src(paths.admin_js.src)
    .pipe(uglify())
    .pipe(rename({ suffix: ".min" }))
    .pipe(gulp.dest(paths.admin_js.dest));
});


// Watch for changes
gulp.task("watch", function () {
  gulp.watch(paths.scss.src, gulp.series("cleanMinifiedCSS", "minify-css"));
  gulp.watch(paths.admin_css.src, gulp.series("cleanMinifiedAdminCSS", "minify-admin-css"));
  gulp.watch(paths.js.src, gulp.series("cleanMinifiedJs", "minify-js"));
  gulp.watch(paths.admin_js.src, gulp.series("cleanMinifiedAdminJs", "minify-admin-js"));
  gulp.watch(paths.scss.src, gulp.series(...task_keys));
});


// Export tasks
exports.default = gulp.series(
  "clean-zip",
  "clean-build",
  "cleanMinifiedCSS",
  "cleanMinifiedAdminCSS",
  "minify-css",
  "minify-admin-css",
  "cleanMinifiedJs",
  "cleanMinifiedAdminJs",
  "minify-js",
  "minify-admin-js",
  "makepot",
  "copy",
  "make-zip"
);

exports.minifyCss = gulp.series("cleanMinifiedCSS", "minify-css");
exports.minifyAdminCss = gulp.series("cleanMinifiedAdminCSS", "minify-admin-css");
exports.minifyJs = gulp.series("cleanMinifiedJs", "minify-js");
exports.minifyAdminJs = gulp.series("cleanMinifiedAdminJs", "minify-admin-js");
exports.watch = gulp.series("watch");
