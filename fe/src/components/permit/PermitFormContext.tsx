'use client';

import { createContext, useContext } from 'react';

/**
 * Which part of a permit form the current user may fill at this stage.
 * - request: nothing here; the request (GWP section A and B) has its own page
 * - fill:    pemohon completes the form
 * - hse:     HSE completes its part while verifying
 * - view:    read only
 */
export type PermitFormMode = 'fill' | 'hse' | 'view';

interface PermitFormAccess {
  mode: PermitFormMode;
  /** detail_data keys the system fills when someone signs; never typed by hand. */
  autoFields: Set<string>;
}

const PermitFormContext = createContext<PermitFormAccess>({ mode: 'fill', autoFields: new Set() });

export const PermitFormProvider = PermitFormContext.Provider;

export const usePermitFormAccess = () => useContext(PermitFormContext);
