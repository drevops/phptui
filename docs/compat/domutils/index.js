export * from 'domutils-v4';

// 'css-select' 5 and 'cheerio-select' 2 read 'isTag' from 'domutils', and
// version 4 does not export it.
export const isTag = (node) => ['tag', 'script', 'style'].includes(node.type);
