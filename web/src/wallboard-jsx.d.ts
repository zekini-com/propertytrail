import type { JSX as ReactJSX } from 'react';

/*
 * @zekini/wallboard-react ships its TypeScript source, written against React 18, where `JSX` was a global
 * namespace. React 19 moved it to `React.JSX`. This puts the one name the package uses back, for the type
 * check only; nothing is emitted.
 */
declare global {
    namespace JSX {
        type Element = ReactJSX.Element;
    }
}
