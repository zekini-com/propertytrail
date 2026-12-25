/**
 * Testing Library waits 1 second by default, which a busy machine overruns while a chain of
 * mocked requests renders (PTR-82). A passing wait still returns as soon as the element is there.
 */
import { configure } from '@testing-library/react';

configure({ asyncUtilTimeout: 5_000 });
