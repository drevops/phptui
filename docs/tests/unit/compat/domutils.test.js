const { execFileSync } = require('child_process');
const path = require('path');

const docsDir = path.resolve(__dirname, '../../..');

// Jest cannot 'require()' an ES module from 'node_modules', so each script runs
// in a plain Node process, as the docs build does.
const run = (script) => JSON.parse(execFileSync(process.execPath, ['-e', script], { cwd: docsDir, encoding: 'utf8' }));

const html = '<main><style>a{}</style><script>1</script><!-- fig --><h2>Apple</h2><p class="x">Pear</p><p>Plum</p><h2>Kiwi</h2></main>';

describe('domutils compat package', () => {
  test('exports everything domutils exports, plus isTag', () => {
    const { missing, extra } = run(`
      const compat = Object.keys(require('domutils'));
      const upstream = Object.keys(require('domutils-v4'));
      console.log(JSON.stringify({ missing: upstream.filter((name) => !compat.includes(name)), extra: compat.filter((name) => !upstream.includes(name)) }));
    `);

    expect(missing).toEqual([]);
    expect(extra).toEqual(['isTag']);
  });

  test('isTag agrees with domhandler for every node type', () => {
    const { actual, expected } = run(`
      const types = Object.values(require('domelementtype').ElementType);
      const check = (isTag) => types.filter((type) => isTag({ type }));
      console.log(JSON.stringify({ actual: check(require('domutils').isTag), expected: check(require('domhandler').isTag) }));
    `);

    expect(actual).toEqual(expected);
    expect(actual).toHaveLength(3);
  });

  test.each([
    ['the search index', '@easyops-cn/docusaurus-search-local'],
    ['the blog plugin', '@docusaurus/plugin-content-blog'],
  ])('cheerio of %s selects and traverses', (_, parent) => {
    const actual = run(`
      const { createRequire } = require('module');
      const $ = createRequire(require.resolve('${parent}'))('cheerio').load(${JSON.stringify(html)});
      console.log(JSON.stringify({
        headings: $('main').find('h1, h2').map((_, element) => $(element).text()).get(),
        between: $('h2').first().nextUntil('h1, h2').text(),
        filtered: $('p').filter('.x').text(),
        positional: $('p:eq(1)').text(),
      }));
    `);

    expect(actual).toEqual({ headings: ['Apple', 'Kiwi'], between: 'PearPlum', filtered: 'Pear', positional: 'Plum' });
  });

  test('renderkid renders markup', () => {
    const actual = run(`
      const { createRequire } = require('module');
      const RenderKid = createRequire(require.resolve('pretty-error'))('renderkid');
      const kid = new RenderKid();
      kid.style({ 'fruit name': { marginLeft: 2 } });
      console.log(JSON.stringify(kid.render('<fruit><name>Apple</name></fruit>', false)));
    `);

    expect(actual).toContain('  Apple');
  });
});
